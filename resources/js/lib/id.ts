/**
 * Short sortable ids: prefix + base36 timestamp + six random base36 chars –
 * the same format `App\Support\Ids::make()` produces on the server, because
 * ids created offline are stored as they are.
 */
const RANDOM_LENGTH = 6
const ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyz'

export function createId(prefix = ''): string {
  const time = Date.now().toString(36)
  const bytes = new Uint8Array(RANDOM_LENGTH)
  crypto.getRandomValues(bytes)
  let random = ''
  for (const byte of bytes) random += ALPHABET[byte % ALPHABET.length]
  return `${prefix}${time}${random}`
}
