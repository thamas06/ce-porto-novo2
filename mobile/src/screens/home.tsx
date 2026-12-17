import { useFocusEffect, useNavigation } from '@react-navigation/native';
import * as Sharing from 'expo-sharing';
import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Image, Linking, Platform, Pressable, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { captureRef } from 'react-native-view-shot';
import { api, media, query } from '../api';
import { useApp, useFetch, usePaged } from '../app';
import { ago, capital, longDate, relativeDay, time } from '../dates';
import { openLink, shareText } from '../links';
import { usePlayer } from '../player';
import { Avatar, Badge, Btn, Card, Chips, Empty, Icon, IconBtn, IconName, Line, List, Page, Search, Sheet, Title, Txt } from '../ui';

const verseText = (v: any) => `« ${v.text} »\n${v.reference} (${v.version})`;

/** Réactions et favori, partagés entre l'accueil et la page du verset. */
function useVerse(initial: any) {
  const { active, fail, say } = useApp();
  const [verse, setVerse] = useState(initial);
  useEffect(() => setVerse(initial), [initial]);
  const need = () => { if (!active) say('Réservé aux membres validés.', true); return active; };
  const react = async (type: string) => {
    if (!need()) return;
    const before = verse;
    const mine = verse.my_reaction === type ? null : type;
    setVerse({ ...verse, my_reaction: mine, reactions: Object.fromEntries(Object.entries(verse.reactions).map(([k, n]) => [k, (n as number) - (verse.my_reaction === k ? 1 : 0) + (mine === k ? 1 : 0)])) });
    try { await api('POST', `verses/${verse.id}/react`, { type: mine }); } catch (e) { setVerse(before); fail(e); }
  };
  const favorite = async () => {
    if (!need()) return;
    const enabled = !verse.favorite;
    try { await api('POST', `favorites/verse/${verse.id}`, { enabled }); setVerse({ ...verse, favorite: enabled }); } catch (e) { fail(e); }
  };
  return { verse, react, favorite };
}
function Reactions({ v }: { v: ReturnType<typeof useVerse> }) {
  const { c } = useApp();
  return <View style={{ flexDirection: 'row', gap: 8 }}>{([['amen', 'Amen', 'hand-right'], ['like', "J'aime", 'heart']] as [string, string, IconName][]).map(([k, label, icon]) => { const on = v.verse.my_reaction === k; return <Pressable key={k} accessibilityRole="button" accessibilityState={{ selected: on }} accessibilityLabel={`${label}, ${v.verse.reactions[k]}`} onPress={() => v.react(k)} style={{ flexDirection: 'row', alignItems: 'center', gap: 6, minHeight: 44, paddingHorizontal: 14, borderRadius: 99, backgroundColor: on ? c.brand : c.soft }}><Icon name={(on ? icon : `${icon}-outline`) as IconName} size={18} color={on ? c.onBrand : c.accent} /><Txt size={14} bold color={on ? c.onBrand : c.accent}>{label}{v.verse.reactions[k] ? ` ${v.verse.reactions[k]}` : ''}</Txt></Pressable>; })}</View>;
}

function ProgramRow({ p }: { p: any }) {
  const nav = useNavigation<any>();
  return <Line icon="calendar-outline" title={p.title} subtitle={`${relativeDay(p.starts_at)}, ${time(p.starts_at)}${p.location ? ` · ${p.location}` : ''}`} onPress={() => nav.navigate('Program', { id: p.id, occurrence: p })} />;
}

function VerseCard({ verse }: { verse: any }) {
  const nav = useNavigation<any>();
  const { c } = useApp();
  const v = useVerse(verse);
  return (
    <Card>
      <Pressable accessibilityRole="button" accessibilityLabel="Ouvrir le verset du jour" onPress={() => nav.navigate('Verse', { id: verse.id })} style={{ gap: 8, marginBottom: 14 }}>
        <Txt size={14} bold color={c.gold}>Verset du jour</Txt>
        <Txt size={20} style={{ fontFamily: Platform.select({ ios: 'Georgia', default: 'serif' }) }}>« {v.verse.text} »</Txt>
        <Txt size={15} bold color={c.accent}>{v.verse.reference}</Txt>
        {!!v.verse.commentary && <Txt size={15} muted numberOfLines={2}>{v.verse.commentary}</Txt>}
      </Pressable>
      <Reactions v={v} />
    </Card>
  );
}

export function HomeScreen() {
  const nav = useNavigation<any>();
  const { session, church, c, unread, refresh, active, setPrefs } = useApp();
  const home = useFetch('home');
  const inset = useSafeAreaInsets();
  const shown = useRef(false);
  useFocusEffect(useCallback(() => { if (shown.current) { home.reload(); refresh(); } shown.current = true; }, [home.reload, refresh]));
  const d = home.data;
  const pinned = d?.announcements ?? [];
  const links: [string, IconName, () => void][] = [
    ['Annuaire', 'people-outline', () => nav.navigate('Directory')], ['Chants', 'musical-notes-outline', () => nav.navigate('Library', { tab: 'songs' })], ['Messages', 'headset-outline', () => nav.navigate('Library', { tab: 'resources' })], ['Anniversaires', 'gift-outline', () => nav.navigate('Birthdays')],
  ];
  return (
    <View style={{ flex: 1, paddingTop: inset.top, backgroundColor: c.card }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, paddingLeft: 16, paddingRight: 6, paddingVertical: 6, borderBottomWidth: 1, borderColor: c.line }}>
        {church.logo && <Image source={{ uri: media(church.logo) }} style={{ width: 38, height: 38, borderRadius: 10 }} />}
        <View style={{ flex: 1 }}><Txt size={18} bold numberOfLines={1}>{session ? `Bonjour ${session.member?.first_names?.split(' ')[0] ?? session.user.name}` : church.name}</Txt><Txt size={13} muted numberOfLines={1}>{capital(longDate(new Date().toISOString()))}</Txt></View>
        {session ? <View><IconBtn icon="notifications-outline" label={unread ? `Notifications, ${unread} non lues` : 'Notifications'} onPress={() => nav.navigate('Notifications')} />{unread > 0 && <View pointerEvents="none" style={{ position: 'absolute', top: 6, right: 6, minWidth: 18, height: 18, borderRadius: 9, backgroundColor: c.danger, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 4 }}><Txt size={10} bold color={c.dark ? '#111' : '#fff'} maxFontSizeMultiplier={1}>{unread > 99 ? '99+' : unread}</Txt></View>}</View> : <Btn small label="Se connecter" onPress={() => setPrefs({ guest: false })} />}
      </View>
      <Page refreshing={home.loading && !!d} onRefresh={home.reload}>
        {session?.user.status === 'pending' && <Card style={{ backgroundColor: c.goldSoft, borderColor: c.goldSoft }}><Txt bold color={c.gold}>Inscription en attente</Txt><Txt size={15}>Un responsable va valider votre compte. Vous aurez ensuite accès à la bibliothèque, à l'annuaire et aux discussions.</Txt></Card>}
        {!d ? <Empty text="" loading={home.loading} error={home.error} retry={home.reload} /> : (
          <>
            {pinned.filter((a: any) => a.level === 'urgent').map((a: any) => <Card key={a.id} onPress={() => nav.navigate('Announcement', { id: a.id })} style={{ borderColor: c.danger, borderWidth: 2 }}><Badge text="Urgent" tone="danger" /><Txt size={18} bold style={{ marginTop: 6 }}>{a.title}</Txt><Txt size={15} muted numberOfLines={2}>{a.content}</Txt></Card>)}
            {d.verse && <VerseCard verse={d.verse} />}
            {active && <View style={{ flexDirection: 'row', gap: 8 }}>{links.map(([label, icon, go]) => <Pressable key={label} accessibilityRole="button" accessibilityLabel={label} onPress={go} style={{ flex: 1, alignItems: 'center', gap: 6, paddingVertical: 12 }}><View style={{ width: 52, height: 52, borderRadius: 16, backgroundColor: c.soft, alignItems: 'center', justifyContent: 'center' }}><Icon name={icon} size={25} color={c.accent} /></View><Txt size={12} numberOfLines={1} maxFontSizeMultiplier={1}>{label}</Txt></Pressable>)}</View>}
            <Card><Title action={<Btn small kind="plain" style={{ borderWidth: 0 }} label="Tout voir" onPress={() => nav.navigate('Announcements')} />}>Annonces</Title>{pinned.filter((a: any) => a.level !== 'urgent').length ? pinned.filter((a: any) => a.level !== 'urgent').map((a: any) => <Line key={a.id} icon="megaphone-outline" title={a.title} subtitle={a.content} onPress={() => nav.navigate('Announcement', { id: a.id })} />) : <Txt muted>Pas d'autre annonce en ce moment.</Txt>}</Card>
            <Card><Title>Prochains programmes</Title>{d.programs.length ? d.programs.map((p: any) => <ProgramRow key={`${p.id}${p.starts_at}`} p={p} />) : <Txt muted>Aucun programme prévu.</Txt>}</Card>
            {!!d.birthdays?.length && <Card><Title>Anniversaires</Title>{d.birthdays.map((b: any) => <Line key={b.id} left={<Avatar uri={b.photo} name={b.name} />} title={b.name} subtitle={b.today ? "C'est aujourd'hui !" : `Le ${b.day}`} onPress={() => nav.navigate('Member', { id: b.id })} />)}</Card>}
            {(church.address || church.phone) && <Card><Title>Nous trouver</Title>{!!church.address && <Line icon="location-outline" title={church.address} onPress={() => Linking.openURL(`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(church.address)}`)} />}{!!church.phone && <Line icon="call-outline" title={church.phone} onPress={() => Linking.openURL(`tel:${church.phone}`)} />}</Card>}
          </>
        )}
      </Page>
    </View>
  );
}

export function AnnouncementsScreen() {
  const nav = useNavigation<any>();
  const list = usePaged('announcements', true);
  return <List list={list} empty="Aucune annonce pour le moment." icon="megaphone-outline" render={(a) => (
    <Card onPress={() => nav.navigate('Announcement', { id: a.id })}><View style={{ flexDirection: 'row', gap: 8, alignItems: 'center' }}>{a.level !== 'normal' && <Badge text={a.level_label} tone={a.level === 'urgent' ? 'danger' : 'gold'} />}<Txt size={13} muted>{ago(a.published_at)} · {a.target_label}</Txt></View><Txt size={17} bold>{a.title}</Txt><Txt size={15} muted numberOfLines={2}>{a.content}</Txt></Card>
  )} />;
}
export function AnnouncementScreen({ route }: any) {
  const { data: a, loading, error, reload } = useFetch(`announcements/${route.params.id}`);
  if (!a) return <Page><Empty text="" loading={loading} error={error} retry={reload} /></Page>;
  return (
    <Page>
      {a.level !== 'normal' && <Badge text={a.level_label} tone={a.level === 'urgent' ? 'danger' : 'gold'} />}
      <Txt size={24} bold>{a.title}</Txt><Txt size={14} muted>{capital(longDate(a.published_at))} · {a.author} · {a.target_label}</Txt>
      {a.image && <Image source={{ uri: media(a.image) }} accessibilityLabel="Image de l'annonce" resizeMode="contain" style={{ width: '100%', height: 300, borderRadius: 16 }} />}
      <Txt selectable size={17}>{a.content}</Txt>
      {a.attachment && <Btn icon="document-attach-outline" kind="plain" label={a.attachment_name ?? 'Ouvrir la pièce jointe'} onPress={() => Linking.openURL(media(a.attachment)!)} />}
      <Btn icon="share-social-outline" kind="plain" label="Partager" onPress={() => shareText(`${a.title}\n\n${a.content}`)} />
    </Page>
  );
}

export function VersesScreen() {
  const nav = useNavigation<any>();
  const { active } = useApp();
  const [search, setSearch] = useState('');
  const [tab, setTab] = useState('all');
  const list = usePaged(query('verses', { search, favorites: tab === 'fav' }), !search);
  return <List list={list} empty={tab === 'fav' ? 'Aucun verset favori.' : 'Aucun verset trouvé.'} icon="book-outline"
    header={<View style={{ gap: 12 }}><Search value={search} onChange={setSearch} placeholder="Chercher un mot ou une référence" />{active && <Chips items={[['all', 'Tous'], ['fav', 'Favoris']]} value={tab} onChange={setTab} />}</View>}
    render={(v) => <Card onPress={() => nav.navigate('Verse', { id: v.id })}><Txt size={13} muted>{relativeDay(v.date)}</Txt><Txt size={17} numberOfLines={3}>« {v.text} »</Txt><Txt size={14} bold>{v.reference}</Txt></Card>} />;
}
export function VerseScreen({ route }: any) {
  const { data, loading, error, reload } = useFetch(`verses/${route.params.id}`);
  if (!data) return <Page><Empty text="" loading={loading} error={error} retry={reload} /></Page>;
  return <VerseDetail data={data} />;
}
function VerseDetail({ data }: { data: any }) {
  const nav = useNavigation<any>();
  const { c, church, say } = useApp();
  const player = usePlayer();
  const v = useVerse(data);
  const [image, setImage] = useState(false);
  const card = useRef<React.ComponentRef<typeof View>>(null);
  const x = v.verse;
  const shareImage = async () => {
    if (Platform.OS === 'web') { say("Disponible dans l'application installée sur le téléphone.", true); return; }
    try { await Sharing.shareAsync(await captureRef(card, { format: 'png', quality: 1 }), { mimeType: 'image/png', dialogTitle: 'Partager le verset' }); } catch { say("L'image n'a pas pu être partagée.", true); }
  };
  return (
    <Page>
      <Txt muted>{capital(longDate(x.date))}</Txt>
      <Txt size={24} selectable style={{ fontFamily: Platform.select({ ios: 'Georgia', default: 'serif' }) }}>« {x.text} »</Txt>
      <Txt size={17} bold color={c.accent}>{x.reference} ({x.version})</Txt>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}><Reactions v={v} /><IconBtn icon={x.favorite ? 'bookmark' : 'bookmark-outline'} label={x.favorite ? 'Retirer des favoris' : 'Ajouter aux favoris'} color={c.accent} onPress={v.favorite} /></View>
      {x.commentary_audio && <Btn kind="plain" icon="play" label="Écouter le commentaire" onPress={() => player.play([{ key: `verse:${x.id}`, type: 'voice', id: x.id, title: x.reference, subtitle: 'Commentaire du verset', url: x.commentary_audio }])} />}
      {!!x.commentary && <Card style={{ gap: 6 }}><Txt bold>Commentaire</Txt><Txt selectable size={17}>{x.commentary}</Txt></Card>}
      <View style={{ flexDirection: 'row', gap: 10 }}><Btn style={{ flex: 1 }} kind="plain" icon="text" label="Texte" onPress={() => shareText(verseText(x))} /><Btn style={{ flex: 1 }} icon="image-outline" label="Image" onPress={() => setImage(true)} /></View>
      <Btn kind="plain" label="Versets précédents" onPress={() => nav.navigate('Verses')} />
      {image && (
        <Sheet title="Partager en image" onClose={() => setImage(false)}>
          <View ref={card} collapsable={false} style={{ backgroundColor: c.brand, padding: 28, gap: 18, minHeight: 320, justifyContent: 'center', borderRadius: 4 }}>
            <Txt size={x.text.length > 180 ? 18 : 23} color={c.onBrand} style={{ fontFamily: Platform.select({ ios: 'Georgia', default: 'serif' }) }}>« {x.text} »</Txt><Txt size={17} bold color={c.onBrand}>{x.reference}</Txt><Txt size={13} color={c.onBrand} style={{ opacity: 0.8 }}>{church.name} · {x.version}</Txt>
          </View>
          <Btn icon="logo-whatsapp" label="Partager" onPress={shareImage} />
        </Sheet>
      )}
    </Page>
  );
}

const TYPES: Record<string, IconName> = { verse: 'book-outline', announcement: 'megaphone-outline', program: 'calendar-outline', birthday: 'gift-outline', message: 'chatbubbles-outline', resource: 'library-outline' };
export function NotificationsScreen() {
  const nav = useNavigation<any>();
  const { c, setUnread, fail } = useApp();
  const list = usePaged('notifications', true);
  const read = (id?: number) => { api('POST', 'notifications/read', { id }).then((r) => { if (r?.unread !== undefined) setUnread(r.unread); else if (!id) setUnread(0); }).catch(id ? () => {} : fail); list.set((n) => (!id || n.id === id ? { ...n, read_at: n.read_at ?? 'x' } : n)); };
  return <List list={list} empty="Aucune notification." icon="notifications-outline" header={list.rows.some((n) => !n.read_at) ? <Btn small kind="plain" label="Tout marquer comme lu" onPress={() => read()} /> : undefined}
    render={(n) => <Card onPress={() => { read(n.id); openLink(nav, n.link); }} style={{ flexDirection: 'row', gap: 14, backgroundColor: n.read_at ? c.card : c.soft }}><Icon name={TYPES[n.type] ?? 'notifications-outline'} color={c.accent} /><View style={{ flex: 1 }}><Txt bold={!n.read_at}>{n.title}</Txt><Txt size={15} muted>{n.body}</Txt><Txt size={13} muted>{ago(n.created_at)}</Txt></View></Card>} />;
}
