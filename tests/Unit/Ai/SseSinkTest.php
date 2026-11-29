<?php

declare(strict_types=1);

use App\Services\Ai\SseSink;

/** @return array{0: SseSink, 1: ArrayObject<int, array<string, mixed>>} */
function recordingSink(): array
{
    $events = new ArrayObject;

    return [new SseSink(fn (array $event) => $events->append($event)), $events];
}

it('passes on each event as soon as its line is complete, however the chunks fall', function (): void {
    [$sink, $events] = recordingSink();

    $sink->write('data: {"n":1}'."\n\n".'data: {"n"');
    expect($events->getArrayCopy())->toBe([['n' => 1]]);

    $sink->write(':2}'."\n\n".'data: [DONE]'."\n\n");
    expect($events->getArrayCopy())->toBe([['n' => 1], ['n' => 2]]);
});

it('ignores comments, empty data and broken JSON and reads a last line without newline', function (): void {
    [$sink, $events] = recordingSink();

    $sink->write(": keep-alive\n\ndata:\n\ndata: {broken\n\ndata: {\"last\":true}");
    expect($events->getArrayCopy())->toBe([]);

    $sink->finish();
    expect($events->getArrayCopy())->toBe([['last' => true]]);
});

it('keeps the bytes so an error answer can be read as a whole', function (): void {
    [$sink] = recordingSink();

    $sink->write('{"error":{"message":"Unauthorized"}}');

    expect($sink->wasWritten())->toBeTrue()
        ->and((string) $sink)->toBe('{"error":{"message":"Unauthorized"}}');
});

it('reads a body handed over in one piece', function (): void {
    [$sink, $events] = recordingSink();

    $sink->consume("data: {\"n\":1}\n\ndata: [DONE]\n\n");
    $sink->finish();

    expect($sink->wasWritten())->toBeFalse()
        ->and($events->getArrayCopy())->toBe([['n' => 1]]);
});
