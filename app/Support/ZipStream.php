<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Writes a ZIP archive as a stream, without ever holding it in memory.
 *
 * For the full backup. It can grow to several gigabytes, and `ext/zip` wants
 * the result as a file first – twice the space on a web host that is short of
 * it anyway.
 *
 * **Stored, not deflated** (method 0): the content of a backup is almost all
 * compressed already – JPEG, PDF, docx. **ZIP64** where needed: the classic
 * format cannot hold a file or an archive over four gigabytes, and a silently
 * broken archive is the worst thing that can happen to a backup.
 */
final class ZipStream
{
    private const LIMIT = 0xFFFFFFFF;

    /** @var list<array{name:string, crc:int, size:int, offset:int, stamp:array{time:int, date:int}}> */
    private array $entries = [];

    private int $offset = 0;

    /** @var array{time:int, date:int} */
    private array $stamp;

    /** @param  \Closure(string):void  $write */
    public function __construct(private \Closure $write)
    {
        $this->stamp = self::dosTime(null);
    }

    /**
     * Where the archive stands – what a later request needs to go on writing
     * it (App\Services\Backup\AutoBackup works in steps).
     *
     * @return array{entries: list<array{name:string, crc:int, size:int, offset:int, stamp:array{time:int, date:int}}>, offset: int, stamp: array{time:int, date:int}}
     */
    public function state(): array
    {
        return ['entries' => $this->entries, 'offset' => $this->offset, 'stamp' => $this->stamp];
    }

    /**
     * Goes on with an archive whose first part is written already; `$write`
     * appends to it.
     *
     * @param  array{entries: list<array{name:string, crc:int, size:int, offset:int, stamp:array{time:int, date:int}}>, offset: int, stamp: array{time:int, date:int}}  $state
     * @param  \Closure(string):void  $write
     */
    public static function resume(array $state, \Closure $write): self
    {
        $zip = new self($write);
        $zip->entries = $state['entries'];
        $zip->offset = $state['offset'];
        $zip->stamp = $state['stamp'];

        return $zip;
    }

    /**
     * Date and time as ZIP keeps them – local time, two-second steps, nothing before 1980.
     *
     * @return array{time:int, date:int}
     */
    private static function dosTime(?int $timestamp): array
    {
        $t = getdate(max($timestamp ?? time(), 315619200));

        return [
            'time' => ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2),
            'date' => (($t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday'],
        ];
    }

    private function out(string $bytes): void
    {
        ($this->write)($bytes);
        $this->offset += strlen($bytes);
    }

    /** Size and checksum go in front – then no data descriptor is needed after the data. */
    /** @param  array{time:int, date:int}  $stamp */
    private function header(string $name, int $crc, int $size, array $stamp): int
    {
        $offset = $this->offset;
        $big = $size >= self::LIMIT;
        $extra = $big ? pack('vvPP', 0x0001, 16, $size, $size) : '';
        $this->out("PK\x03\x04".pack(
            'vvvvvVVVvv',
            $big ? 45 : 20, 0x0800, 0,
            $stamp['time'], $stamp['date'],
            $crc,
            $big ? self::LIMIT : $size,
            $big ? self::LIMIT : $size,
            strlen($name), strlen($extra),
        ).$name.$extra);

        return $offset;
    }

    /** $modified: the Unix time the entry carries – now if left out. */
    public function addText(string $name, string $data, ?int $modified = null): void
    {
        $crc = crc32($data);
        $stamp = $modified !== null ? self::dosTime($modified) : $this->stamp;
        $offset = $this->header($name, $crc, strlen($data), $stamp);
        $this->out($data);
        $this->entries[] = ['name' => $name, 'crc' => $crc, 'size' => strlen($data), 'offset' => $offset, 'stamp' => $stamp];
    }

    /** From disk, piece by piece – memory stays calm. */
    public function addFile(string $name, string $path, ?int $modified = null): bool
    {
        if (! is_file($path) || ($size = filesize($path)) === false) {
            return false;
        }
        $crc = (int) hexdec(hash_file('crc32b', $path) ?: '0');
        $stamp = $modified !== null ? self::dosTime($modified) : $this->stamp;
        $offset = $this->header($name, $crc, $size, $stamp);
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        while (! feof($handle)) {
            $piece = fread($handle, 262144);
            if ($piece === false || $piece === '') {
                break;
            }
            $this->out($piece);
        }
        fclose($handle);
        $this->entries[] = ['name' => $name, 'crc' => $crc, 'size' => $size, 'offset' => $offset, 'stamp' => $stamp];

        return true;
    }

    /** The central directory at the end – without it this would only be a concatenation. */
    public function finish(): void
    {
        $start = $this->offset;
        foreach ($this->entries as $entry) {
            $bigFile = $entry['size'] >= self::LIMIT;
            $farBack = $entry['offset'] >= self::LIMIT;
            $extra = '';
            if ($bigFile || $farBack) {
                $fields = ($bigFile ? pack('PP', $entry['size'], $entry['size']) : '').($farBack ? pack('P', $entry['offset']) : '');
                $extra = pack('vv', 0x0001, strlen($fields)).$fields;
            }
            $this->out("PK\x01\x02".pack(
                'vvvvvvVVVvvvvvVV',
                $bigFile || $farBack ? 45 : 20, $bigFile || $farBack ? 45 : 20,
                0x0800, 0,
                $entry['stamp']['time'], $entry['stamp']['date'],
                $entry['crc'],
                $bigFile ? self::LIMIT : $entry['size'],
                $bigFile ? self::LIMIT : $entry['size'],
                strlen($entry['name']), strlen($extra), 0, 0, 0, 0,
                $farBack ? self::LIMIT : $entry['offset'],
            ).$entry['name'].$extra);
        }
        $size = $this->offset - $start;
        $count = count($this->entries);
        $zip64 = $count >= 0xFFFF || $start >= self::LIMIT || $size >= self::LIMIT;
        if ($zip64) {
            $end = $this->offset;
            $this->out("PK\x06\x06".pack('PvvVVPPPP', 44, 45, 45, 0, 0, $count, $count, $size, $start));
            $this->out("PK\x06\x07".pack('VPV', 0, $end, 1));
        }
        $this->out("PK\x05\x06".pack(
            'vvvvVVv', 0, 0,
            $zip64 ? 0xFFFF : $count, $zip64 ? 0xFFFF : $count,
            $zip64 ? self::LIMIT : $size, $zip64 ? self::LIMIT : $start, 0,
        ));
    }
}
