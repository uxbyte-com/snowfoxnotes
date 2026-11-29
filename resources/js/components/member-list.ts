/**
 * Search and role filter of the account list (Settings → Mitglieder). Runs in
 * the browser on the rendered rows – `data-name` and `data-role` – so typing
 * costs no round trip, and rows the server adds or removes count right away.
 */
import { containsFolded } from '../lib/search'
import type { AlpineThis } from '../types/alpine'

interface MemberListState {
  query: string
  /** A role (`admin`, `user`, `reader`) or `all`. */
  role: string
}

interface MemberListMethods {
  shows(this: This, row: HTMLElement): boolean
  empty(this: This): boolean
}

type This = AlpineThis<MemberListState & MemberListMethods>

export function memberList(): MemberListState & MemberListMethods {
  return {
    query: '',
    role: 'all',

    shows(row) {
      return (
        (this.role === 'all' || row.dataset.role === this.role) && containsFolded(row.dataset.name ?? '', this.query)
      )
    },

    empty() {
      const rows = Array.from(this.$root.querySelectorAll<HTMLElement>('.member'))
      return rows.length > 0 && !rows.some((row) => this.shows(row))
    },
  }
}
