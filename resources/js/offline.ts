/**
 * Entry of the offline view (`/offline`): registers its Alpine component and
 * the offline store. Livewire starts Alpine on load by itself when no
 * configuration is present.
 */
import { offlineApp } from './components/offline-app'
import { Alpine } from './livewire'
import { offline } from './offline/store'

Alpine.data('offlineApp', offlineApp)
Alpine.store('offline', offline)
