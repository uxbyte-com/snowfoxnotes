/**
 * Entry point of the main view: start Livewire, register Alpine components
 * and stores, set up gestures and the offline cache.
 */
import { Endpoint, Page } from './lib/endpoints'
import { t } from './lib/i18n'
import { Alpine, Livewire } from './livewire'
import { installPrefs, prefs } from './stores/prefs'
import { offline } from './offline/store'
import { workspace } from './components/workspace'
import { noteList } from './components/note-list'
import { noteEditor } from './components/note-editor'
import { installDragDrop } from './ui/dragdrop'
import { noticeDialog } from './ui/dialog'
import { createBridge } from './bridge'
import { watchKeyboardInset } from './lib/viewport'
import { url } from './lib/urls'
import { settingsPage } from './components/settings'
import { assistant } from './components/assistant'
import { pumpIfWaiting } from './lib/pdf-text'
import { pdfNotes } from './components/pdf-notes'
import { pdfViewer } from './components/pdf-viewer'
import { renameInput } from './components/rename-input'
import { segmented } from './components/segmented'
import { versionsDialog } from './components/versions-dialog'
import { copyButton } from './components/copy-button'
import { memberList } from './components/member-list'
import { helpPage } from './components/help-page'
import { tagField } from './components/tag-field'
import { logoutForm } from './components/logout-form'
import { AppEvent, LivewireEvent, listen, listenLivewire } from './lib/events'
import { Selector } from './lib/dom-contract'
import { WorkerMessage } from './lib/service-worker-contract'
import { releaseAllLocks } from './lib/scroll-lock'

window.NotesApp = createBridge()

Alpine.store('prefs', prefs)
Alpine.store('offline', offline)
Alpine.store('net', Alpine.reactive({ online: navigator.onLine }))
Alpine.store('drag', Alpine.reactive<{ kind: string | null }>({ kind: null }))

window.addEventListener('online', () => (Alpine.store('net').online = true))
window.addEventListener('offline', () => (Alpine.store('net').online = false))
listen(AppEvent.dndState, ({ kind }) => (Alpine.store('drag').kind = kind))

Alpine.data('workspace', workspace)
Alpine.data('noteList', noteList)
Alpine.data('noteEditor', noteEditor)
Alpine.data('settingsPage', settingsPage)
Alpine.data('assistant', assistant)
Alpine.data('pdfNotes', pdfNotes)
Alpine.data('pdfViewer', pdfViewer)
Alpine.data('tagField', tagField)
Alpine.data('renameInput', renameInput)
Alpine.data('segmented', segmented)
Alpine.data('versionsDialog', versionsDialog)
Alpine.data('copyButton', copyButton)
Alpine.data('memberList', memberList)
Alpine.data('helpPage', helpPage)
Alpine.data('logoutForm', logoutForm)

installPrefs()
installDragDrop()
watchKeyboardInset()
// Dialogs and the image viewer hang on <body>; a page change swaps it without closing them.
// `navigating`, not `navigated`: the latter also fires on the first load, when the tour may already hold a lock.
document.addEventListener('livewire:navigating', () => releaseAllLocks())

// Refresh notes kept offline, deliver what was written offline.
void offline.startOnline()
listenLivewire(LivewireEvent.noteSaved, ({ id }) => offline.noteSaved(id))
// A change in a folder shared only for reading – the menus hide most of them, this catches the rest.
listenLivewire(LivewireEvent.accessDenied, ({ message }) => void noticeDialog(t('Nur zum Lesen'), message))

// Recognize the text of PDFs that are still waiting, step by step.
pumpIfWaiting()

/*
 * The service worker keeps the offline view and the marked files. The main
 * view itself always comes from the server.
 */
if ('serviceWorker' in navigator && window.isSecureContext) {
  void navigator.serviceWorker.register(url(Endpoint.serviceWorker), { scope: url(Page.home) }).catch(() => undefined)
  // Signed in: now the offline view can be fetched and kept.
  if (document.querySelector(Selector.app)) {
    void navigator.serviceWorker.ready.then((registration) =>
      registration.active?.postMessage({ type: WorkerMessage.cacheShell }),
    )
  }
}

Livewire.start()
