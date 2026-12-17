import { onMounted, reactive, watch } from 'vue'
import { api, notify, query } from './api'

/** Liste paginée avec recherche et filtres. */
export function useList(url, filters = {}) {
  const list = reactive({ filters: { search: '', ...filters }, page: 1, rows: [], extra: {}, last: 1, total: 0, loading: true, load })
  let latest = 0
  async function load() {
    const id = ++latest
    list.loading = true
    try {
      const data = await api('GET', query(url, { ...list.filters, page: list.page }))
      if (id !== latest) return
      Object.assign(list, { rows: data.data, extra: data, last: data.last_page, total: data.total })
      if (!data.data.length && list.page > 1) list.page = data.last_page
    } catch (e) {
      if (id === latest) notify(e.message, 'error')
    } finally {
      if (id === latest) list.loading = false
    }
  }
  let timer
  watch(() => ({ ...list.filters }), () => { clearTimeout(timer); timer = setTimeout(() => { if (list.page === 1) load(); else list.page = 1 }, 250) })
  watch(() => list.page, load)
  onMounted(load)
  return list
}

/** Exécute une action en signalant l'erreur ; renvoie vrai si elle a réussi. */
export function useAction() {
  const state = reactive({ busy: false, run })
  async function run(action, message) {
    state.busy = true
    try {
      await action()
      if (message) notify(message)
      return true
    } catch (e) {
      notify(e.message, 'error')
      return false
    } finally {
      state.busy = false
    }
  }
  return state
}
