/**
 * The signed-in account's role, rendered by the server onto `<html>`.
 * Nothing is decided here: the server rejects what readers may not do. The
 * browser only hides those controls so nobody clicks into the void.
 */
import { HtmlData } from './dom-contract'

export type Role = 'admin' | 'user' | 'reader'

export function role(): Role {
  const value = document.documentElement.dataset[HtmlData.role]
  return value === 'admin' || value === 'reader' ? value : 'user'
}

export function canWrite(): boolean {
  return role() !== 'reader'
}

/** Whether this account may use the AI. Absent in the offline view, which has no AI. */
export function canUseAi(): boolean {
  return document.documentElement.dataset[HtmlData.ai] === '1'
}
