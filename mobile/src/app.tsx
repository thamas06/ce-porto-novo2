import AsyncStorage from '@react-native-async-storage/async-storage';
import NetInfo from '@react-native-community/netinfo';
import React, { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { AppState, useColorScheme } from 'react-native';
import { api, ApiError, clearCache, loadToken, readCache, saveToken, setOnExpired, writeCache } from './api';
import { clearDownloads, loadDownloads } from './downloads';
import { forgetPushToken, registerPush } from './push';

type Prefs = { size: number; theme: 'auto' | 'light' | 'dark'; guest: boolean };
export type Choice = { label: string; danger?: boolean; onPress?: () => void };
type Dialog = { title: string; message?: string; choices: Choice[] };
export type Session = { user: any; member: any; hideable: Record<string, string> };

const PREFS: Prefs = { size: 1, theme: 'auto', guest: false };
const Ctx = createContext<any>(null);

function mix(hex: string, other: string, ratio: number) {
  const n = (h: string, i: number) => parseInt(h.slice(i, i + 2), 16);
  return `#${[1, 3, 5].map((i) => Math.round(n(hex, i) * (1 - ratio) + n(other, i) * ratio).toString(16).padStart(2, '0')).join('')}`;
}
const light = (hex: string) => { const [r, g, b] = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16)); return (r * 299 + g * 587 + b * 114) / 1000 > 150; };

function colors(primary: string, dark: boolean) {
  const brand = /^#[0-9a-f]{6}$/i.test(primary) ? primary : '#1e3a8a';
  return dark
    ? { dark, brand: mix(brand, '#000000', 0.15), onBrand: light(brand) ? '#111827' : '#ffffff', accent: mix(brand, '#ffffff', 0.62), soft: mix(brand, '#0f172a', 0.55), bg: '#0b1220', card: '#162033', text: '#f1f5f9', muted: '#a3b1c6', line: '#2a3850', danger: '#f87171', gold: '#fbbf24', goldSoft: '#3b2f12', field: '#0f192b' }
    : { dark, brand, onBrand: light(brand) ? '#111827' : '#ffffff', accent: light(brand) ? mix(brand, '#000000', 0.5) : brand, soft: mix(brand, '#ffffff', 0.9), bg: '#f5f6fa', card: '#ffffff', text: '#0f172a', muted: '#56637a', line: '#e0e5ee', danger: '#b91c1c', gold: '#b45309', goldSoft: '#fef3c7', field: '#ffffff' };
}
export type Colors = ReturnType<typeof colors>;

export function AppProvider({ children }: { children: React.ReactNode }) {
  const [ready, setReady] = useState(false);
  const [session, setSession] = useState<Session | null>(null);
  const [church, setChurch] = useState<any>({ name: 'CE Porto-Novo', color: '#1e3a8a' });
  const [prefs, setPrefsState] = useState(PREFS);
  const [online, setOnline] = useState(true);
  const [unread, setUnread] = useState(0);
  const [toast, setToast] = useState<{ text: string; error?: boolean } | null>(null);
  const [dialog, ask] = useState<Dialog | null>(null);
  const system = useColorScheme();
  const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

  const say = useCallback((text: string, error = false) => {
    clearTimeout(timer.current);
    setToast({ text, error });
    timer.current = setTimeout(() => setToast(null), error ? 5000 : 2800);
  }, []);
  const fail = useCallback((e: unknown) => say(e instanceof Error ? e.message : 'Une erreur est survenue.', true), [say]);

  const setPrefs = useCallback((changes: Partial<Prefs>) => setPrefsState((p) => {
    const next = { ...p, ...changes };
    AsyncStorage.setItem('prefs', JSON.stringify(next));
    return next;
  }), []);

  const accept = useCallback((data: any) => {
    const next = { user: data.user, member: data.member, hideable: data.hideable };
    setSession(next);
    writeCache('me', next);
  }, []);

  const forget = useCallback(async () => {
    await saveToken(null);
    await Promise.all([clearCache(), clearDownloads()]);
    setUnread(0);
    setSession(null);
  }, []);

  const signIn = useCallback(async (data: any) => {
    await clearCache();
    await saveToken(data.token);
    accept(data);
    setPrefs({ guest: false });
    registerPush();
  }, [accept, setPrefs]);

  const signOut = useCallback(async () => {
    const push_token = await forgetPushToken();
    await api('POST', 'auth/logout', { push_token }).catch(() => {});
    await forget();
  }, [forget]);

  const refresh = useCallback(async () => {
    api('GET', 'church').then((c) => { setChurch(c); writeCache('church', c); }).catch(() => {});
    if (!(await AsyncStorage.getItem('cache:me'))) return;
    api('GET', 'me').then(accept).catch(() => {});
    api('GET', 'notifications').then((n) => setUnread(n.unread)).catch(() => {});
  }, [accept]);

  useEffect(() => {
    setOnExpired(() => { forget(); say('Votre session a pris fin. Reconnectez-vous.', true); });
    (async () => {
      const [token, stored, me, info] = await Promise.all([loadToken(), AsyncStorage.getItem('prefs'), readCache<Session>('me'), readCache<any>('church'), loadDownloads()]);
      if (stored) try { setPrefsState({ ...PREFS, ...JSON.parse(stored) }); } catch { /* préférences illisibles */ }
      if (info) setChurch(info);
      if (token && me) { setSession(me); registerPush(); }
      else if (token) await api('GET', 'me').then(accept).catch(() => {});
      setReady(true);
      refresh();
    })();
    const net = NetInfo.addEventListener((s) => setOnline(s.isConnected !== false));
    const app = AppState.addEventListener('change', (s) => { if (s === 'active') refresh(); });
    return () => { net(); app.remove(); };
  }, [accept, forget, refresh, say]);

  const c = useMemo(() => colors(church.color, prefs.theme === 'auto' ? system === 'dark' : prefs.theme === 'dark'), [church.color, prefs.theme, system]);
  const value = useMemo(() => ({ ready, session, church, prefs, online, unread, toast, dialog, c, active: session?.user.status === 'active', setUnread, setPrefs, say, fail, ask, accept, signIn, signOut, refresh }),
    [ready, session, church, prefs, online, unread, toast, dialog, c, setPrefs, say, fail, accept, signIn, signOut, refresh]);
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export const useApp = (): {
  ready: boolean; session: Session | null; church: any; prefs: Prefs; online: boolean; unread: number; toast: { text: string; error?: boolean } | null; dialog: Dialog | null; c: Colors; active: boolean;
  setUnread: (n: number) => void; setPrefs: (p: Partial<Prefs>) => void; say: (t: string, error?: boolean) => void; fail: (e: unknown) => void; ask: (d: Dialog | null) => void; accept: (d: any) => void; signIn: (d: any) => Promise<void>; signOut: () => Promise<void>; refresh: () => void;
} => useContext(Ctx);

/** Charge une adresse ; la dernière réponse reste lisible sans connexion. */
export function useFetch<T = any>(path: string | null, cache = true) {
  const [state, setState] = useState<{ path: string | null; data: T | null; error: string | null; stale: boolean }>({ path: null, data: null, error: null, stale: false });
  const [loading, setLoading] = useState(true);
  const latest = useRef(0);
  const load = useCallback(async () => {
    if (!path) { setLoading(false); return; }
    const id = ++latest.current;
    setLoading(true);
    if (cache) {
      const saved = await readCache<T>(path);
      if (id !== latest.current) return;
      setState((s) => (saved && s.path !== path ? { path, data: saved, error: null, stale: true } : s));
    }
    try {
      const data = await api<T>('GET', path);
      if (id !== latest.current) return;
      setState({ path, data, error: null, stale: false });
      if (cache) writeCache(path, data);
    } catch (e) {
      if (id !== latest.current) return;
      setState((s) => ({ ...s, data: s.path === path ? s.data : null, path, error: e instanceof ApiError ? e.message : 'Erreur' }));
    } finally {
      if (id === latest.current) setLoading(false);
    }
  }, [path, cache]);
  useEffect(() => { load(); }, [load]);
  const set = useCallback((fn: (d: T) => T) => setState((s) => (s.data ? { ...s, data: fn(s.data) } : s)), []);
  return { data: state.path === path ? state.data : null, error: state.path === path ? state.error : null, loading, reload: load, set };
}

/** Liste paginée : la page suivante se charge en arrivant en bas. */
export function usePaged(path: string | null, cache = false) {
  const first = useFetch<any>(path, cache);
  const [more, setMore] = useState<{ path: string | null; rows: any[]; page: number }>({ path: null, rows: [], page: 1 });
  const busy = useRef(false);
  const extra = more.path === path ? more : { rows: [], page: 1 };
  const reload = useCallback(async () => { setMore({ path: null, rows: [], page: 1 }); await first.reload(); }, [first.reload]);
  const next = useCallback(async () => {
    if (busy.current || !path || !first.data || extra.page >= first.data.last_page) return;
    busy.current = true;
    try {
      const data = await api('GET', `${path}${path.includes('?') ? '&' : '?'}page=${extra.page + 1}`);
      setMore({ path, rows: [...extra.rows, ...data.data], page: extra.page + 1 });
    } catch { /* nouvel essai au prochain défilement */ } finally { busy.current = false; }
  }, [path, first.data, extra]);
  const seen = new Set<any>();
  const rows = [...(first.data?.data ?? []), ...extra.rows].filter((r) => !seen.has(r.id) && seen.add(r.id));
  const set = (fn: (r: any) => any) => { first.set((d) => ({ ...d, data: d.data.map(fn) })); setMore((m) => ({ ...m, rows: m.rows.map(fn) })); };
  return { ...first, rows, next, reload, set };
}
