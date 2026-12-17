import AsyncStorage from '@react-native-async-storage/async-storage';
import { Directory, File, Paths } from 'expo-file-system';
import { useSyncExternalStore } from 'react';
import { Platform } from 'react-native';
import { api, media } from './api';

/** Fichiers gardés dans l'espace privé de l'application. */
export type Downloaded = { key: string; type: 'song' | 'resource'; item: any; file: string; size: number };
type State = { items: Record<string, Downloaded>; busy: Record<string, true> };

const KEY = 'downloads';
const native = Platform.OS !== 'web';
let state: State = { items: {}, busy: {} };
const listeners = new Set<() => void>();
const folder = () => new Directory(Paths.document, 'telechargements');
// Le dossier de l'application change d'adresse à chaque mise à jour sur iPhone : seul le nom est enregistré.
const fileOf = (name: string) => new File(folder(), name);

function update(next: Partial<State>, persist = true) {
  state = { ...state, ...next };
  listeners.forEach((l) => l());
  if (persist) AsyncStorage.setItem(KEY, JSON.stringify(state.items));
}

export async function loadDownloads() {
  if (!native) return;
  try {
    const items: Record<string, Downloaded> = JSON.parse((await AsyncStorage.getItem(KEY)) ?? '{}');
    update({ items: Object.fromEntries(Object.entries(items).filter(([, d]) => fileOf(d.file).exists)) }, false);
  } catch { /* liste illisible : elle sera recréée */ }
}

export const useDownloads = () => useSyncExternalStore((l) => { listeners.add(l); return () => listeners.delete(l); }, () => state);
export const localFile = (key: string) => (state.items[key] ? fileOf(state.items[key].file) : null);

export async function download(type: Downloaded['type'], item: any) {
  if (!native) throw new Error("Le téléchargement est disponible dans l'application installée sur le téléphone.");
  const key = `${type}:${item.id}`;
  if (state.busy[key] || state.items[key]) return;
  update({ busy: { ...state.busy, [key]: true } }, false);
  const name = `${type}-${item.id}.${(item.file_name ?? item.file.split('?')[0]).split('.').pop()}`;
  const target = fileOf(name);
  try {
    if (!folder().exists) folder().create({ intermediates: true });
    const fresh = await api('GET', `${type}s/${item.id}`); // adresse signée du jour
    const file = await File.downloadFileAsync(media(fresh.file)!, target, { idempotent: true });
    update({ items: { ...state.items, [key]: { key, type, item: { ...item, ...fresh }, file: name, size: file.size ?? 0 } } });
  } catch (e) {
    try { if (target.exists) target.delete(); } catch { /* rien à nettoyer */ }
    throw e instanceof Error && e.name === 'ApiError' ? e : new Error('Le téléchargement a échoué. Vérifiez votre connexion et l\'espace libre.');
  } finally {
    const { [key]: _, ...busy } = state.busy;
    update({ busy }, false);
  }
}

export function removeDownload(key: string) {
  const { [key]: gone, ...items } = state.items;
  if (gone) { try { fileOf(gone.file).delete(); } catch { /* déjà supprimé */ } }
  update({ items });
}

export async function clearDownloads() {
  if (!native) return;
  try { if (folder().exists) folder().delete(); } catch { /* rien à supprimer */ }
  update({ items: {} });
}
