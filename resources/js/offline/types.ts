/** The records kept on this device for offline use. */
import type { FileStore } from '../lib/markdown'

/** `all` means: everything, including what is added later. */
export type MarkKind = 'note' | 'folder' | 'all'

/** Something marked "offline verfügbar" on this device. */
export interface Mark {
  /** `note:ID`, `folder:ID` or `all`. */
  key: string
  kind: MarkKind
  id: string
  name: string
  at: number
}

export interface OfflineNote {
  id: string
  title: string
  markdown: string
  tags: string[]
  folderId: string | null
  folderPath: string
  author: string
  pinned: boolean
  /** 0 for a note created offline that the server does not know yet. */
  revision: number
  createdAt: number
  updatedAt: number
  files: FileStore
  pdf: { fileId: string; name: string; pages: number } | null
}

export interface OfflineFolder {
  id: string
  parentId: string | null
  name: string
  color: string
  icon: string
}

/** Written offline – the latest state per note. */
export interface QueuedChange {
  id: string
  /** Revision the writing started from. 0 for a note created offline. */
  base: number
  title: string
  markdown: string
  tags: string[]
  folderId: string | null
  created: boolean
  changedAt: number
}

export interface OfflinePackage {
  notes: OfflineNote[]
  folders: OfflineFolder[]
  /** Ids of all notes the package covers (directly or via a folder). */
  covered: string[]
  /** Absolute URLs of the images, attachments and PDFs to keep. */
  files: string[]
  bytes?: number
  /** More notes than a package holds – the oldest are missing. */
  truncated?: boolean
}

/** Bookkeeping about the last package, stored next to it. */
export interface PackageMeta {
  key: 'package'
  covered: string[]
  lastSync: number
  bytes?: number
  truncated?: boolean
}

/** What "everything offline" would take – shown before switching it on. */
export interface OfflineScope {
  notes: number
  files: number
  bytes: number
  limit: number
}

export type SyncStatus = 'applied' | 'conflict' | 'created' | 'missing'

export interface SyncResult {
  results: { id: string; status: SyncStatus; revision?: number }[]
}
