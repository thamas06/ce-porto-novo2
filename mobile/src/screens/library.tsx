import { useNavigation } from '@react-navigation/native';
import * as Sharing from 'expo-sharing';
import React, { useEffect, useState } from 'react';
import { Image, Linking, Platform, View } from 'react-native';
import { WebView } from 'react-native-webview';
import { api, media, query, SERVER } from '../api';
import { useApp, useFetch, usePaged } from '../app';
import { dayKey, shortDate } from '../dates';
import { download, Downloaded, localFile, removeDownload, useDownloads } from '../downloads';
import { shareText } from '../links';
import { resourceTrack, songTrack, usePlayer } from '../player';
import { Badge, Btn, Card, Chips, Empty, Field, Icon, IconBtn, IconName, Line, List, Page, Search, Segments, Sheet, Title, Txt } from '../ui';

export const megabytes = (n?: number | null) => (n ? (n < 100000 ? `${Math.ceil(n / 1024)} Ko` : `${(n / 1048576).toFixed(1).replace('.', ',')} Mo`) : '');
const ICONS: Record<string, IconName> = { audio: 'headset', written: 'document-text', book: 'book', teaching: 'school', document: 'document' };

export function Cover({ uri, icon, size = 54 }: { uri?: string | null; icon: IconName; size?: number }) {
  const { c } = useApp();
  return uri ? <Image source={{ uri: media(uri) }} style={{ width: size, height: size, borderRadius: size / 6 }} /> : <View style={{ width: size, height: size, borderRadius: size / 6, backgroundColor: c.soft, alignItems: 'center', justifyContent: 'center' }}><Icon name={icon} size={size / 2} color={c.accent} /></View>;
}
/** Page réservée aux membres validés. */
export function MembersOnly({ title }: { title: string }) {
  const { session, setPrefs } = useApp();
  return <Page top><Txt size={26} bold>{title}</Txt><Empty icon="lock-closed-outline" text={session ? "Votre compte n'est pas encore validé. Vous aurez accès à cette partie dès qu'un responsable aura confirmé votre inscription." : 'Connectez-vous avec un compte membre pour accéder à cette partie.'} />{!session && <Btn label="Se connecter ou créer un compte" onPress={() => setPrefs({ guest: false })} />}</Page>;
}
export function DownloadBtn({ type, item }: { type: Downloaded['type']; item: any }) {
  const { fail, say, ask, c } = useApp();
  const d = useDownloads();
  const key = `${type}:${item.id}`;
  if (!item.file) return null;
  if (d.busy[key]) return <IconBtn icon="hourglass-outline" label="Téléchargement en cours" disabled onPress={() => {}} />;
  return d.items[key] ? <IconBtn icon="checkmark-circle" color={c.accent} label="Téléchargé. Toucher pour retirer" onPress={() => ask({ title: 'Retirer du téléphone ?', message: item.title, choices: [{ label: 'Retirer', danger: true, onPress: () => removeDownload(key) }] })} />
    : <IconBtn icon="arrow-down-circle-outline" label="Télécharger" onPress={() => download(type, item).then(() => say('Disponible sans connexion.')).catch(fail)} />;
}
function useFavorite(type: 'song' | 'resource', item: any) {
  const { fail } = useApp();
  const [on, setOn] = useState<boolean>(!!item?.favorite);
  useEffect(() => setOn(!!item?.favorite), [item?.id, item?.favorite]);
  return [on, () => { setOn(!on); api('POST', `favorites/${type}/${item.id}`, { enabled: !on }).catch((e) => { setOn(on); fail(e); }); }] as const;
}
export function FavoriteBtn({ type, item }: { type: 'song' | 'resource'; item: any }) {
  const { c } = useApp();
  const [on, toggle] = useFavorite(type, item);
  return <IconBtn icon={on ? 'heart' : 'heart-outline'} color={on ? c.danger : undefined} label={on ? 'Retirer des favoris' : 'Ajouter aux favoris'} onPress={toggle} />;
}

export function LibraryScreen({ route }: any) {
  const { active } = useApp();
  const [tab, setTab] = useState<'resources' | 'songs'>(route.params?.tab ?? 'resources');
  useEffect(() => { if (route.params?.tab) setTab(route.params.tab); }, [route.params]);
  if (!active) return <MembersOnly title="Bibliothèque" />;
  const head = <><Txt size={26} bold>Bibliothèque</Txt><Segments items={[['resources', 'Messages et livres'], ['songs', 'Musique']]} value={tab} onChange={setTab} /></>;
  return tab === 'resources' ? <Resources head={head} /> : <Songs head={head} />;
}

const useOffline = (type: Downloaded['type']) => Object.values(useDownloads().items).filter((d) => d.type === type).map((d) => d.item);
const match = (item: any, search: string) => `${item.title} ${item.author ?? ''} ${item.artist ?? ''}`.toLowerCase().includes(search.toLowerCase());

function Resources({ head }: { head: React.ReactNode }) {
  const nav = useNavigation<any>();
  const [search, setSearch] = useState('');
  const [filter, setFilter] = useState('');
  const [year, setYear] = useState<number | ''>('');
  const offline = useOffline('resource');
  const saved = filter === 'saved';
  const list = usePaged(saved ? null : query('resources', { search, year, favorites: filter === 'fav', type: filter === 'fav' ? '' : filter }), !search);
  const types = Object.entries((useFetch('resources').data?.types ?? {}) as Record<string, string>);
  const now = Number(dayKey().slice(0, 4));
  return <List top list={saved ? { rows: offline.filter((r) => match(r, search)), loading: false, error: null, reload: () => {} } : list} empty={saved ? 'Rien de téléchargé pour le moment.' : 'Aucun résultat.'} icon="library-outline"
    header={<View style={{ gap: 12 }}>{head}<Search value={search} onChange={setSearch} placeholder="Titre, prédicateur ou thème" /><Chips items={[['', 'Tout'], ['fav', 'Favoris'], ['saved', 'Téléchargés'], ...types]} value={filter} onChange={setFilter} />{!saved && <Chips<number | ''> items={[['', 'Toutes les années'], ...Array.from({ length: 6 }, (_, i) => [now - i, String(now - i)] as [number, string])]} value={year} onChange={setYear} />}</View>}
    render={(r) => <Card onPress={() => nav.navigate('Resource', { id: r.id })} label={r.title} style={{ flexDirection: 'row', alignItems: 'center', gap: 14, padding: 12 }}><Cover uri={r.cover} icon={ICONS[r.type] ?? 'document'} /><View style={{ flex: 1 }}><Txt size={16} bold numberOfLines={2}>{r.title}</Txt><Txt size={13} muted numberOfLines={1}>{[r.author, r.type_label, r.date && shortDate(r.date)].filter(Boolean).join(' · ')}</Txt></View><DownloadBtn type="resource" item={r} /></Card>} />;
}

export function ResourceScreen({ route }: any) {
  const nav = useNavigation<any>();
  const { c, fail } = useApp();
  const player = usePlayer();
  const key = `resource:${route.params.id}`;
  const saved = useDownloads().items[key];
  const remote = useFetch(`resources/${route.params.id}`);
  const r = remote.data ?? saved?.item;
  if (!r) return <Page><Empty text="" loading={remote.loading} error={remote.error} retry={remote.reload} /></Page>;
  const current = player.track?.key === key;
  const open = async () => {
    const file = localFile(key);
    if (file) {
      try { await file.preview(); } catch { await Sharing.shareAsync(file.uri, { mimeType: r.mime }).catch(fail); }
    } else if (r.mime === 'application/pdf') nav.navigate('Reader', { id: r.id, url: r.file, title: r.title });
    else Linking.openURL(media(r.file)!).catch(fail);
    if (!r.is_audio) api('POST', `plays/resource/${r.id}`).catch(() => {});
  };
  return (
    <Page>
      <View style={{ alignItems: 'center', gap: 12 }}><Cover uri={r.cover} icon={ICONS[r.type] ?? 'document'} size={150} /><Txt size={23} bold style={{ textAlign: 'center' }}>{r.title}</Txt><Txt muted style={{ textAlign: 'center' }}>{[r.author, r.theme, r.date && shortDate(r.date)].filter(Boolean).join(' · ')}</Txt><Badge center text={[r.type_label, megabytes(r.size)].filter(Boolean).join(' · ')} /></View>
      {r.file && (r.is_audio ? <Btn icon={current && player.playing ? 'pause' : 'play'} label={current && player.playing ? 'Pause' : 'Écouter'} onPress={() => (current ? player.toggle() : player.play([resourceTrack(r)]))} /> : <Btn icon="book-outline" label={r.mime === 'application/pdf' || saved ? 'Lire' : 'Ouvrir'} onPress={open} />)}
      <View style={{ flexDirection: 'row', justifyContent: 'center', gap: 20 }}><FavoriteBtn type="resource" item={r} /><DownloadBtn type="resource" item={r} /><IconBtn icon="share-social-outline" label="Partager" onPress={() => shareText([r.title, r.author].filter(Boolean).join(', '), key)} /></View>
      {!!r.description && <Txt size={16}>{r.description}</Txt>}
      {!!r.body && <Card style={{ borderColor: c.line }}><Txt size={18} selectable style={{ lineHeight: undefined }}>{r.body}</Txt></Card>}
      {r.file && !r.is_audio && r.mime !== 'application/pdf' && <Txt size={13} muted>Ce type de fichier s'ouvre dans une autre application de votre téléphone.</Txt>}
    </Page>
  );
}

export function ReaderScreen({ route }: any) {
  const nav = useNavigation<any>();
  const { c } = useApp();
  const { id, url, title } = route.params;
  // Adresse fraîche : celle d'une page gardée en mémoire peut avoir expiré.
  const [src, setSrc] = useState<string | null>(null);
  useEffect(() => { nav.setOptions({ title }); api('GET', `resources/${id}`).then((r) => setSrc(r.file)).catch(() => setSrc(url)); }, [id, nav, title, url]);
  if (!src) return <Empty text="" loading />;
  const uri = `${SERVER}/lecteur?src=${encodeURIComponent(src)}`;
  if (Platform.OS === 'web') return React.createElement('iframe', { src: uri, title, style: { border: 0, flex: 1 } });
  return <WebView source={{ uri }} originWhitelist={[SERVER]} style={{ flex: 1, backgroundColor: c.bg }} startInLoadingState renderLoading={() => <View style={{ position: 'absolute', inset: 0 }}><Empty text="" loading /></View>} renderError={() => <View style={{ position: 'absolute', inset: 0, backgroundColor: c.bg }}><Empty text="" error="Le document n'a pas pu être chargé. Vérifiez votre connexion." /></View>} />;
}

// ─── Musique ───────────────────────────────────────────────────────────
function SongRow({ song, onPlay, onMore }: { song: any; onPlay: () => void; onMore?: () => void }) {
  const { c } = useApp();
  const { track } = usePlayer();
  const on = track?.key === `song:${song.id}`;
  return <Card onPress={onPlay} label={`${song.file ? 'Écouter' : 'Lire les paroles de'} ${song.title}`} style={{ flexDirection: 'row', alignItems: 'center', gap: 12, padding: 10, borderColor: on ? c.brand : c.line }}><Cover uri={song.cover} icon={song.file ? 'musical-notes' : 'text'} size={48} /><View style={{ flex: 1 }}><Txt bold numberOfLines={1} color={on ? c.accent : undefined}>{song.title}</Txt><Txt size={13} muted numberOfLines={1}>{[song.artist, song.category_label].filter(Boolean).join(' · ')}</Txt></View>{onMore && <IconBtn icon="ellipsis-vertical" size={20} label={`Options de ${song.title}`} onPress={onMore} />}</Card>;
}
function usePlaySongs() {
  const nav = useNavigation<any>();
  const player = usePlayer();
  return (songs: any[], song: any) => {
    if (!song.file) { nav.navigate('Song', { id: song.id, song }); return; }
    const playable = songs.filter((s) => s.file);
    player.play(playable.map(songTrack), playable.findIndex((s) => s.id === song.id));
    nav.navigate('Player');
  };
}

function Songs({ head }: { head: React.ReactNode }) {
  const nav = useNavigation<any>();
  const { fail, say } = useApp();
  const [search, setSearch] = useState('');
  const [filter, setFilter] = useState('');
  const [menu, setMenu] = useState<any>(null);
  const [name, setName] = useState('');
  const saved = filter === 'saved';
  const offline = useOffline('song');
  const list = usePaged(saved ? null : query('songs', { search, favorites: filter === 'fav', category: filter === 'fav' ? '' : filter }), !search);
  const categories = Object.entries((useFetch('songs').data?.categories ?? {}) as Record<string, string>);
  const playlists = useFetch<any[]>('playlists');
  useEffect(() => nav.addListener('focus', playlists.reload), [nav, playlists.reload]);
  const rows = saved ? offline.filter((s) => match(s, search)) : list.rows;
  const play = usePlaySongs();
  const savePlaylist = async (p: any | null) => {
    try {
      if (p) await api('PUT', `playlists/${p.id}`, { name: p.name, song_ids: [...new Set([...p.songs.map((s: any) => s.id), menu.id])] });
      else await api('POST', 'playlists', { name: name.trim(), song_ids: menu?.id ? [menu.id] : [] });
      say(menu?.id ? 'Ajouté à la liste.' : 'Liste créée.'); setMenu(null); setName(''); playlists.reload();
    } catch (e) { fail(e); }
  };
  return (
    <>
      <List top list={saved ? { rows, loading: false, error: null, reload: () => {} } : list} empty={saved ? 'Aucun chant téléchargé.' : 'Aucun chant trouvé.'} icon="musical-notes-outline"
        header={<View style={{ gap: 12 }}>{head}<Search value={search} onChange={setSearch} placeholder="Titre, artiste ou paroles" /><Chips items={[['', 'Tout'], ['fav', 'Favoris'], ['saved', 'Téléchargés'], ...categories]} value={filter} onChange={setFilter} />
          {!search && !filter && <Card><Title action={<IconBtn icon="add" label="Nouvelle liste" onPress={() => setMenu({})} />}>Mes listes</Title>{playlists.data?.length ? playlists.data.map((p) => <Line key={p.id} icon="list" title={p.name} subtitle={`${p.songs.length} chant${p.songs.length > 1 ? 's' : ''}`} onPress={() => nav.navigate('Playlist', { id: p.id })} />) : <Txt size={14} muted>Regroupez vos chants préférés dans une liste.</Txt>}</Card>}
          {rows.some((s) => s.file) && <Btn icon="play" label="Tout écouter" onPress={() => play(rows, rows.find((s) => s.file))} />}</View>}
        render={(s) => <SongRow song={s} onPlay={() => play(rows, s)} onMore={() => setMenu(s)} />} />
      {menu && (
        <Sheet title={menu.title ?? 'Nouvelle liste'} onClose={() => setMenu(null)}>
          {menu.id && <><View style={{ flexDirection: 'row', justifyContent: 'space-around' }}><FavoriteBtn type="song" item={menu} /><DownloadBtn type="song" item={menu} /><IconBtn icon="text" label="Paroles" onPress={() => { setMenu(null); nav.navigate('Song', { id: menu.id, song: menu }); }} /><IconBtn icon="share-social-outline" label="Partager" onPress={() => shareText([menu.title, menu.artist].filter(Boolean).join(', '), `song:${menu.id}`)} /></View><Txt bold>Ajouter à une liste</Txt>{playlists.data?.map((p) => <Line key={p.id} icon="list" title={p.name} onPress={() => savePlaylist(p)} />)}</>}
          <Field label="Nom de la nouvelle liste" value={name} onChangeText={setName} maxLength={100} /><Btn label="Créer la liste" disabled={!name.trim()} onPress={() => savePlaylist(null)} />
        </Sheet>
      )}
    </>
  );
}

export function PlaylistScreen({ route }: any) {
  const nav = useNavigation<any>();
  const { ask, fail } = useApp();
  const lists = useFetch<any[]>('playlists');
  const play = usePlaySongs();
  const p = lists.data?.find((x) => x.id === route.params.id);
  useEffect(() => { if (p) nav.setOptions({ title: p.name }); }, [nav, p]);
  if (!p) return <Page><Empty text="Cette liste n'existe plus." loading={lists.loading} error={lists.error} retry={lists.reload} /></Page>;
  const save = (songs: any[]) => api('PUT', `playlists/${p.id}`, { name: p.name, song_ids: songs.map((s) => s.id) }).then(lists.reload).catch(fail);
  const move = (i: number, n: number) => { const s = [...p.songs]; [s[i], s[i + n]] = [s[i + n], s[i]]; save(s); };
  return (
    <Page>
      {p.songs.some((s: any) => s.file) && <Btn icon="play" label="Tout écouter" onPress={() => play(p.songs, p.songs.find((s: any) => s.file))} />}
      {!p.songs.length && <Empty text="Liste vide. Ajoutez des chants depuis la page Musique." icon="musical-notes-outline" />}
      {p.songs.map((s: any, i: number) => <View key={s.id} style={{ flexDirection: 'row', alignItems: 'center' }}><View style={{ flex: 1 }}><SongRow song={s} onPlay={() => play(p.songs, s)} /></View><IconBtn icon="chevron-up" size={20} label={`Monter ${s.title}`} disabled={i === 0} onPress={() => move(i, -1)} /><IconBtn icon="close" size={20} label={`Retirer ${s.title}`} onPress={() => save(p.songs.filter((x: any) => x.id !== s.id))} /></View>)}
      <Btn kind="danger" label="Supprimer la liste" onPress={() => ask({ title: `Supprimer « ${p.name} » ?`, message: 'Les chants restent dans la bibliothèque.', choices: [{ label: 'Supprimer', danger: true, onPress: () => api('DELETE', `playlists/${p.id}`).then(() => nav.goBack()).catch(fail) }] })} />
    </Page>
  );
}

export function SongScreen({ route }: any) {
  const remote = useFetch(`songs/${route.params.id}`);
  const s = remote.data ?? route.params.song;
  const play = usePlaySongs();
  if (!s) return <Page><Empty text="" loading={remote.loading} error={remote.error} retry={remote.reload} /></Page>;
  return <Page><Txt size={24} bold>{s.title}</Txt><Txt muted>{[s.artist, s.album, s.category_label].filter(Boolean).join(' · ')}</Txt><View style={{ flexDirection: 'row' }}><FavoriteBtn type="song" item={s} /><DownloadBtn type="song" item={s} /><IconBtn icon="share-social-outline" label="Partager" onPress={() => shareText([s.title, s.artist].filter(Boolean).join(', '), `song:${s.id}`)} /></View>{s.file && <Btn icon="play" label="Écouter" onPress={() => play([s], s)} />}<Txt size={19} selectable style={{ lineHeight: undefined }}>{s.lyrics ? s.lyrics.replace(/^\[\d+:\d+(\.\d+)?\]\s*/gm, '') : 'Pas de paroles pour ce chant.'}</Txt></Page>;
}
