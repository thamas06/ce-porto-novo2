import AsyncStorage from '@react-native-async-storage/async-storage';
import Constants from 'expo-constants';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

const devHost = Platform.OS === 'web' ? globalThis.location?.hostname : Constants.expoConfig?.hostUri?.split(':')[0];
export const SERVER = (process.env.EXPO_PUBLIC_SERVER_URL || `http://${devHost ?? 'localhost'}:3000`).replace(/\/$/, '');
/** Les adresses de fichiers renvoyées par l'API sont relatives au site. */
export const media = (url?: string | null) => (url ? (url.startsWith('/') ? SERVER + url : url) : undefined);

const TOKEN = 'token';
const web = Platform.OS === 'web';
let token: string | null = null;
let onExpired = () => {};

export async function loadToken() {
  token = web ? await AsyncStorage.getItem(TOKEN) : await SecureStore.getItemAsync(TOKEN).catch(() => null);
  return token;
}
export async function saveToken(value: string | null) {
  token = value;
  if (web) await (value ? AsyncStorage.setItem(TOKEN, value) : AsyncStorage.removeItem(TOKEN));
  else await (value ? SecureStore.setItemAsync(TOKEN, value) : SecureStore.deleteItemAsync(TOKEN));
}
export const setOnExpired = (fn: () => void) => { onExpired = fn; };

export class ApiError extends Error {
  constructor(message: string, public status = 0) { super(message); this.name = 'ApiError'; }
}

function parse(status: number, text: string) {
  let data: any = null;
  try { data = text ? JSON.parse(text) : null; } catch { /* page d'erreur du serveur */ }
  if (status >= 200 && status < 300) return data;
  if (status === 401 && token) onExpired();
  const first = data?.errors && (Object.values(data.errors) as string[][])[0]?.[0];
  throw new ApiError(first ?? (status === 413 ? 'Fichier trop lourd.' : status === 429 ? 'Trop de tentatives. Patientez une minute.' : status >= 500 || !data?.message ? 'Le service est momentanément indisponible.' : data.message), status);
}

export async function api<T = any>(method: string, path: string, body?: object): Promise<T> {
  const abort = new AbortController();
  const timer = setTimeout(() => abort.abort(), 25000);
  let status: number, text: string;
  try {
    const res = await fetch(`${SERVER}/api/${path}`, {
      method, signal: abort.signal, body: body && JSON.stringify(body),
      headers: { Accept: 'application/json', ...(body && { 'Content-Type': 'application/json' }), ...(token && { Authorization: `Bearer ${token}` }) },
    });
    status = res.status;
    text = await res.text();
  } catch {
    throw new ApiError('Pas de connexion internet. Réessayez plus tard.');
  } finally {
    clearTimeout(timer);
  }
  return parse(status, text);
}

export type LocalFile = { uri: string; name: string; type: string };

/** Envoi d'un fichier du téléphone. */
export async function upload<T = any>(path: string, field: string, file: LocalFile, values: Record<string, any> = {}): Promise<T> {
  const form = new FormData();
  for (const [k, v] of Object.entries(values)) {
    if (Array.isArray(v)) v.forEach((x) => form.append(`${k}[]`, String(x)));
    else if (v !== undefined && v !== null) form.append(k, String(v));
  }
  if (web) form.append(field, await (await fetch(file.uri)).blob(), file.name);
  else form.append(field, file as any);
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', `${SERVER}/api/${path}`);
    xhr.setRequestHeader('Accept', 'application/json');
    if (token) xhr.setRequestHeader('Authorization', `Bearer ${token}`);
    xhr.timeout = 180000;
    xhr.onload = () => { try { resolve(parse(xhr.status, xhr.responseText)); } catch (e) { reject(e); } };
    xhr.onerror = xhr.ontimeout = () => reject(new ApiError("L'envoi a échoué. Vérifiez votre connexion."));
    xhr.send(form);
  });
}

export const query = (path: string, params: Record<string, any>) => {
  const q = Object.entries(params).filter(([, v]) => v !== undefined && v !== null && v !== '' && v !== false).map(([k, v]) => `${k}=${encodeURIComponent(v === true ? 1 : v)}`).join('&');
  return q ? `${path}?${q}` : path;
};

// ─── Copie locale, pour lire sans connexion ────────────────────────────
export async function readCache<T>(key: string): Promise<T | null> {
  try { const raw = await AsyncStorage.getItem(`cache:${key}`); return raw ? JSON.parse(raw) : null; } catch { return null; }
}
export const writeCache = (key: string, value: unknown) => AsyncStorage.setItem(`cache:${key}`, JSON.stringify(value)).catch(() => {});
export async function clearCache() {
  const keys = await AsyncStorage.getAllKeys();
  await AsyncStorage.multiRemove(keys.filter((k) => /^(cache|position):/.test(k)));
}
