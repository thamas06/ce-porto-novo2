import { reactive } from 'vue'

const KEY = 'eglise_token'
export const session = reactive({ user: null, member: null, church: { name: 'CE Porto-Novo' } })
export const toasts = reactive([])

let token = localStorage.getItem(KEY)
let nextId = 1

export function notify(message, type = 'success') {
  const id = nextId++
  toasts.push({ id, message, type })
  setTimeout(() => { const i = toasts.findIndex((t) => t.id === id); if (i >= 0) toasts.splice(i, 1) }, type === 'error' ? 7000 : 3500)
}

async function request(method, path, body) {
  const form = body instanceof FormData
  let res
  try {
    res = await fetch(`/api/${path}`, {
      method,
      headers: { Accept: 'application/json', ...(token && { Authorization: `Bearer ${token}` }), ...(body && !form && { 'Content-Type': 'application/json' }) },
      body: form ? body : body && JSON.stringify(body),
    })
  } catch {
    throw new Error('Connexion au serveur impossible.')
  }
  if (res.ok) return res
  const data = await res.json().catch(() => ({}))
  if (res.status === 401 && token) {
    setToken(null)
    location.assign('/connexion')
  }
  const first = data.errors && Object.values(data.errors)[0][0]
  throw new Error(first ?? (res.status === 413 ? 'Fichier trop lourd pour le serveur.' : res.status === 429 ? 'Trop de tentatives. Patientez une minute.' : res.status >= 500 ? 'Le serveur a rencontré une erreur.' : data.message) ?? 'Une erreur est survenue.')
}

export async function api(method, path, body) {
  const res = await request(method, path, body)
  return res.status === 204 ? null : res.json()
}

export function query(path, params = {}) {
  const q = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined && v !== false))
  return q.size ? `${path}?${q}` : path
}

export async function download(path) {
  const res = await request('GET', path)
  const a = document.createElement('a')
  a.href = URL.createObjectURL(await res.blob())
  a.download = /filename="(.+?)"/.exec(res.headers.get('content-disposition') ?? '')?.[1] ?? 'export'
  a.click()
  setTimeout(() => URL.revokeObjectURL(a.href), 10000)
}

/** Transforme un formulaire en envoi avec fichiers ; les champs vides sont envoyés pour pouvoir les effacer. */
export function toForm(values) {
  const form = new FormData()
  for (const [k, v] of Object.entries(values)) {
    if (v === undefined) continue
    if (v instanceof File) form.append(k, v)
    else form.append(k, v === null ? '' : v === true ? '1' : v === false ? '0' : v)
  }
  return form
}

export function setToken(value) {
  token = value
  if (value) localStorage.setItem(KEY, value)
  else localStorage.removeItem(KEY)
}

function apply(data) {
  session.user = data.user
  session.member = data.member
}

export async function login(identifier, password) {
  const data = await api('POST', 'auth/login', { identifier, password, device: 'Panneau web' })
  if (data.verify) throw new Error("Confirmez d'abord votre inscription avec le code reçu, dans l'application mobile.")
  setToken(data.token)
  apply(data)
}

let restored
export function restore() {
  restored ??= Promise.all([
    api('GET', 'church').then((c) => { session.church = c; document.title = `${c.name} — Administration` }).catch(() => {}),
    token ? api('GET', 'me').then(apply).catch(() => {}) : null,
  ])
  return restored
}

export async function logout() {
  await api('POST', 'auth/logout').catch(() => {})
  setToken(null)
  location.assign('/connexion')
}

// ─── Dates, toujours à l'heure de l'église ─────────────────────────────
const timeZone = 'Africa/Porto-Novo'
const day = (v) => (/^\d{4}-\d\d-\d\d$/.test(v) ? new Date(`${v}T12:00:00+01:00`) : new Date(v))
export const formatDate = (v) => (v ? new Intl.DateTimeFormat('fr-FR', { timeZone, day: '2-digit', month: '2-digit', year: 'numeric' }).format(day(v)) : '—')
export const formatDateTime = (v) => (v ? new Intl.DateTimeFormat('fr-FR', { timeZone, dateStyle: 'short', timeStyle: 'short' }).format(new Date(v)) : '—')
export const formatLong = (v) => new Intl.DateTimeFormat('fr-FR', { timeZone, weekday: 'long', day: 'numeric', month: 'long' }).format(day(v))
export const formatTime = (v) => new Intl.DateTimeFormat('fr-FR', { timeZone, hour: '2-digit', minute: '2-digit' }).format(new Date(v))
/** Valeur d'un champ date-heure. */
export const toLocal = (v) => (v ? new Intl.DateTimeFormat('sv-SE', { timeZone, dateStyle: 'short', timeStyle: 'short' }).format(new Date(v)).replace(' ', 'T') : '')
export const today = () => toLocal(new Date()).slice(0, 10)
