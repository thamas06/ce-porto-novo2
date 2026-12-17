import { useFocusEffect, useNavigation } from '@react-navigation/native';
import { RecordingPresets, requestRecordingPermissionsAsync, setAudioModeAsync, useAudioRecorder } from 'expo-audio';
import * as DocumentPicker from 'expo-document-picker';
import * as ImagePicker from 'expo-image-picker';
import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { AppState, FlatList, Image, KeyboardAvoidingView, Linking, Platform, Pressable, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { api, LocalFile, media, query, upload } from '../api';
import { useApp, useFetch } from '../app';
import { ago, clock, dayKey, relativeDay, shortDate, time } from '../dates';
import { usePlayer } from '../player';
import { Avatar, Badge, Btn, Card, Empty, Field, Icon, IconBtn, Line, Page, Search, Sheet, Toggle, Txt } from '../ui';
import { megabytes, MembersOnly } from './library';

const ICONS = { members: 'people', leaders: 'shield-checkmark', finance: 'trending-up' } as const;

export function GroupsScreen() { const { active } = useApp(); return active ? <Groups /> : <MembersOnly title="Discussions" />; }
function Groups() {
  const nav = useNavigation<any>();
  const { c, say, fail } = useApp();
  const list = useFetch<any[]>('groups');
  const first = useRef(true);
  useFocusEffect(useCallback(() => { if (!first.current) list.reload(); first.current = false; }, [list.reload]));
  const join = (g: any) => api('POST', `groups/${g.id}/join`).then((r) => { list.reload(); if (r.membership === 'active') nav.navigate('Chat', { id: g.id }); else say('Demande envoyée. Un modérateur va vous répondre.'); }).catch(fail);
  return (
    <Page top refreshing={list.loading && !!list.data} onRefresh={list.reload}>
      <Txt size={26} bold>Discussions</Txt>
      {!list.data ? <Empty text="" loading={list.loading} error={list.error} retry={list.reload} /> : list.data.map((g) => {
        const inside = g.membership === 'active';
        return (
          <Card key={g.id} label={g.name} onPress={inside ? () => nav.navigate('Chat', { id: g.id }) : undefined} style={{ gap: 10 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}><View style={{ width: 52, height: 52, borderRadius: 26, backgroundColor: c.soft, alignItems: 'center', justifyContent: 'center' }}><Icon name={ICONS[g.type as keyof typeof ICONS] ?? 'chatbubbles'} color={c.accent} /></View>
              <View style={{ flex: 1 }}><View style={{ flexDirection: 'row', gap: 6, alignItems: 'center' }}><Txt size={17} bold style={{ flexShrink: 1 }}>{g.name}</Txt>{g.muted && <Icon name="notifications-off-outline" size={16} />}</View><Txt size={14} muted numberOfLines={1}>{inside && g.last_message ? `${g.last_message.author} : ${g.last_message.text}` : g.description}</Txt></View>
              <View style={{ alignItems: 'flex-end', gap: 4 }}>{inside && g.last_message && <Txt size={12} muted>{ago(g.last_message.at)}</Txt>}{g.unread > 0 && <View style={{ minWidth: 24, height: 24, borderRadius: 12, backgroundColor: c.brand, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 6 }}><Txt size={12} bold color={c.onBrand} maxFontSizeMultiplier={1}>{g.unread}</Txt></View>}</View>
            </View>
            {g.pending_requests > 0 && <Badge tone="gold" text={`${g.pending_requests} demande${g.pending_requests > 1 ? 's' : ''} d'accès`} />}
            {!inside && (g.membership === 'requested' ? <Badge tone="gold" text="Demande en attente" /> : g.membership === 'banned' ? <Badge tone="danger" text="Accès retiré par un modérateur" /> : <><Txt size={14} muted>{g.disclaimer}</Txt><Btn small label={g.membership === 'invited' ? "Accepter l'invitation" : g.type === 'finance' ? "Demander l'accès" : 'Rejoindre'} onPress={() => join(g)} /></>)}
          </Card>
        );
      })}
    </Page>
  );
}

type Msg = any;
const newId = () => `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;

export function ChatScreen({ route }: any) {
  const id = route.params.id;
  const nav = useNavigation<any>();
  const groups = useFetch<any[]>('groups');
  const group = groups.data?.find((g) => g.id === id);
  useEffect(() => { if (group) nav.setOptions({ title: group.name }); }, [group, nav]);
  if (!group) return <Page><Empty text="Groupe introuvable." loading={groups.loading} error={groups.error} retry={groups.reload} /></Page>;
  if (group.membership !== 'active') return <Page><Empty text="Vous n'avez pas accès à ce groupe." icon="lock-closed-outline" /></Page>;
  if (!group.rules_accepted) return <Rules group={group} onDone={groups.reload} />;
  return <Chat group={group} reloadGroup={groups.reload} />;
}

function Rules({ group, onDone }: { group: any; onDone: () => void }) {
  const { c, fail } = useApp();
  return <Page><Txt size={22} bold>Règles du groupe</Txt><Txt size={17}>{group.rules}</Txt>{group.disclaimer && <Card style={{ backgroundColor: c.goldSoft, borderColor: c.goldSoft }}><Txt color={c.gold}>{group.disclaimer}</Txt></Card>}<Btn label="J'accepte les règles" onPress={() => api('PUT', `groups/${group.id}/preferences`, { accept_rules: true }).then(onDone).catch(fail)} /></Page>;
}

function Chat({ group, reloadGroup }: { group: any; reloadGroup: () => void }) {
  const nav = useNavigation<any>();
  const { c, session, fail, say, ask, online } = useApp();
  const inset = useSafeAreaInsets();
  const base = `groups/${group.id}/messages`;
  const [items, setItems] = useState<Msg[]>([]);
  const [pending, setPending] = useState<Msg[]>([]);
  const [info, setInfo] = useState<any>(null);
  const [error, setError] = useState<string | null>(null);
  const [reply, setReply] = useState<Msg | null>(null);
  const [selected, setSelected] = useState<Msg | null>(null);
  const [panel, setPanel] = useState<'' | 'menu' | 'people' | 'search'>('');
  const [reason, setReason] = useState<string | null>(null);
  const [photo, setPhoto] = useState<string | null>(null);
  const sync = useRef({ last: 0, since: '', more: false, busy: false });

  const merge = useCallback((incoming: Msg[], changed: Msg[] = [], reads: Record<string, number> = {}) => setItems((old) => {
    const map = new Map(old.map((m) => [m.id, m]));
    [...incoming, ...changed].forEach((m) => { if (map.has(m.id) || incoming.includes(m)) map.set(m.id, { ...m, read_by: m.read_by ?? map.get(m.id)?.read_by }); });
    Object.entries(reads).forEach(([k, n]) => { const m = map.get(Number(k)); if (m && m.read_by !== n) map.set(m.id, { ...m, read_by: n }); });
    return [...map.values()].sort((a, b) => b.id - a.id);
  }), []);

  const poll = useCallback(async () => {
    const s = sync.current;
    if (s.busy || AppState.currentState === 'background') return;
    s.busy = true;
    try {
      const d = await api('GET', query(base, s.since ? { after: s.last, since: s.since } : {}));
      merge(d.messages, d.changed, d.read_counts);
      if (d.messages.length) { s.last = Math.max(s.last, d.messages[d.messages.length - 1].id); const ids = new Set(d.messages.map((m: Msg) => m.client_id)); setPending((p) => p.filter((m) => !ids.has(m.client_id))); }
      if (!s.since) s.more = d.has_more;
      s.since = d.now;
      setInfo(d);
      setError(null);
    } catch (e: any) { setError(e.message); } finally { s.busy = false; }
  }, [base, merge]);
  useFocusEffect(useCallback(() => { poll(); const t = setInterval(poll, 4000); return () => clearInterval(t); }, [poll]));

  const older = async () => {
    const s = sync.current;
    if (!s.more || s.busy || !items.length) return;
    s.busy = true;
    try { const d = await api('GET', query(base, { before: items[items.length - 1].id })); s.more = d.has_more; merge(d.messages); } catch { /* nouvel essai au prochain défilement */ } finally { s.busy = false; }
  };

  const send = async (m: Msg) => {
    setPending((p) => [{ ...m, failed: false }, ...p.filter((x) => x.client_id !== m.client_id)]);
    const values = { body: m.body || undefined, client_id: m.client_id, reply_to_id: m.reply_to?.id, mentions: m.mentions };
    try {
      const saved = m.local ? await upload(base, 'file', m.local, { ...values, kind: m.type }) : await api('POST', base, values);
      merge([saved]);
      setPending((p) => p.filter((x) => x.client_id !== m.client_id));
    } catch (e) {
      setPending((p) => p.map((x) => (x.client_id === m.client_id ? { ...x, failed: true } : x)));
      fail(e);
    }
  };
  const compose = (body: string, mentions: number[], type = 'text', local?: LocalFile) => {
    send({ id: newId(), client_id: newId(), type, body, mentions, local, mine: true, author: { id: session!.user.id, name: session!.user.name }, created_at: new Date().toISOString(), reply_to: reply && { id: reply.id, author: reply.author.name, text: reply.body || 'Pièce jointe' }, file_name: local?.name });
    setReply(null);
  };
  const act = async (action: () => Promise<any>, message?: string) => { setSelected(null); try { await action(); if (message) say(message); await poll(); } catch (e) { fail(e); } };

  useEffect(() => { nav.setOptions({ headerRight: () => <IconBtn icon="ellipsis-vertical" size={21} label="Options du groupe" onPress={() => setPanel('menu')} /> }); }, [nav]);
  const all = [...pending, ...items];
  const blocked = info?.suspended_until ? `Vous ne pouvez pas écrire jusqu'au ${shortDate(info.suspended_until)}.` : info?.announcement_only && !group.is_moderator ? 'Seuls les modérateurs peuvent écrire en ce moment.' : null;
  const pinned = info?.pinned?.[0];
  return (
    <KeyboardAvoidingView style={{ flex: 1, backgroundColor: c.bg }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={inset.top + 44}>
      {group.disclaimer && <View style={{ backgroundColor: c.goldSoft, paddingHorizontal: 14, paddingVertical: 8 }}><Txt size={13} color={c.gold}>{group.disclaimer}</Txt></View>}
      {pinned && <View style={{ flexDirection: 'row', gap: 10, alignItems: 'center', backgroundColor: c.card, borderBottomWidth: 1, borderColor: c.line, paddingHorizontal: 14, paddingVertical: 10 }}><Icon name="pin" size={18} color={c.accent} /><Txt size={14} numberOfLines={2} style={{ flex: 1 }}>{pinned.body || pinned.file_name || 'Pièce jointe'}</Txt></View>}
      {(error || !online) && items.length > 0 && <View style={{ backgroundColor: c.goldSoft, padding: 6 }}><Txt size={13} color={c.gold} style={{ textAlign: 'center' }}>Reconnexion en cours…</Txt></View>}
      {!info && !items.length ? <Empty text="" loading={!error} error={error} retry={poll} /> : !all.length ? <View style={{ flex: 1 }}><Empty text="Écrivez le premier message." icon="chatbubbles-outline" /></View> : (
        <FlatList style={{ flex: 1 }} inverted data={all} keyExtractor={(m) => m.client_id ?? String(m.id)} onEndReached={older} onEndReachedThreshold={0.4} contentContainerStyle={{ padding: 12, gap: 4, width: '100%', maxWidth: 760, alignSelf: 'center' }} keyboardShouldPersistTaps="handled"
          renderItem={({ item: m, index }) => { const before = all[index + 1]; const newDay = !before || dayKey(before.created_at) !== dayKey(m.created_at); return <>{newDay && <Txt size={12} bold muted style={{ textAlign: 'center', marginVertical: 12 }}>{relativeDay(m.created_at)}</Txt>}<Bubble m={m} head={newDay || before?.author.id !== m.author.id} onHold={() => { if (m.failed) ask({ title: 'Message non envoyé', choices: [{ label: 'Réessayer', onPress: () => send(m) }, { label: 'Supprimer', danger: true, onPress: () => setPending((p) => p.filter((x) => x.client_id !== m.client_id)) }] }); else if (!m.removed && typeof m.id === 'number') setSelected(m); }} onPhoto={setPhoto} /></>; }} />
      )}
      <View style={{ paddingBottom: inset.bottom, backgroundColor: c.card, borderTopWidth: 1, borderColor: c.line }}>{blocked ? <Txt muted style={{ textAlign: 'center', padding: 16 }}>{blocked}</Txt> : <Composer groupId={group.id} reply={reply} onCancelReply={() => setReply(null)} onSend={compose} />}</View>

      {selected && (
        <Sheet title={selected.mine ? 'Votre message' : selected.author.name} onClose={() => { setSelected(null); setReason(null); }}>
          {reason !== null ? <><Field label="Pourquoi signaler ce message ?" value={reason} onChangeText={setReason} multiline maxLength={250} /><Btn label="Envoyer le signalement" disabled={!reason.trim()} onPress={() => { const m = selected; setReason(null); act(() => api('POST', `messages/${m.id}/report`, { reason: reason.trim() }), 'Merci. Un modérateur va examiner ce message.'); }} /></> : <>
            <Txt muted numberOfLines={3}>{selected.body || selected.file_name || 'Pièce jointe'}</Txt>
            {selected.mine && <Txt size={14} muted>{selected.read_by ? `Lu par ${selected.read_by} personne${selected.read_by > 1 ? 's' : ''}` : 'Pas encore lu'}</Txt>}
            {!blocked && <Line icon="arrow-undo-outline" title="Répondre" onPress={() => { setReply(selected); setSelected(null); }} />}
            {group.is_moderator && <Line icon="pin-outline" title={selected.pinned ? 'Retirer l\'épingle' : 'Épingler'} onPress={() => act(() => api('POST', `messages/${selected.id}/pin`, { pinned: !selected.pinned }))} />}
            {!selected.mine && <Line icon="flag-outline" title="Signaler" onPress={() => setReason('')} />}
            {(selected.mine || group.is_moderator) && <Line icon="trash-outline" danger title="Supprimer pour tous" onPress={() => act(() => api('DELETE', `messages/${selected.id}`))} />}
          </>}
        </Sheet>
      )}
      {panel === 'menu' && (
        <Sheet title={group.name} onClose={() => setPanel('')}>
          <Txt muted>{group.description}</Txt>
          <Toggle label="Sourdine" help="Vous restez prévenu si quelqu'un vous mentionne." value={group.muted} onChange={(muted) => api('PUT', `groups/${group.id}/preferences`, { muted }).then(reloadGroup).catch(fail)} />
          <Line icon="search" title="Rechercher dans la discussion" onPress={() => setPanel('search')} /><Line icon="people-outline" title="Participants" onPress={() => setPanel('people')} />
          {group.is_moderator && <Toggle label="Mode annonce seulement" help="Seuls les modérateurs écrivent." value={!!info?.announcement_only} onChange={(announcement_only) => act(() => api('PUT', `groups/${group.id}`, { announcement_only }))} />}
          <Txt bold>Règles du groupe</Txt><Txt size={15}>{group.rules}</Txt>
          {group.type !== 'leaders' && <Line icon="exit-outline" danger title="Quitter le groupe" onPress={() => { setPanel(''); ask({ title: `Quitter ${group.name} ?`, message: group.type === 'finance' ? "Il faudra redemander l'accès pour revenir." : undefined, choices: [{ label: 'Quitter', danger: true, onPress: () => api('POST', `groups/${group.id}/leave`).then(() => nav.goBack()).catch(fail) }] }); }} />}
        </Sheet>
      )}
      {panel === 'people' && <People group={group} onClose={() => { setPanel(''); reloadGroup(); }} />}
      {panel === 'search' && <SearchMessages base={base} onClose={() => setPanel('')} />}
      {photo && <Sheet title="Photo" onClose={() => setPhoto(null)}><Image source={{ uri: photo }} resizeMode="contain" style={{ width: '100%', height: 480 }} /></Sheet>}
    </KeyboardAvoidingView>
  );
}

const Bubble = React.memo(function Bubble({ m, head, onHold, onPhoto }: { m: Msg; head: boolean; onHold: () => void; onPhoto: (uri: string) => void }) {
  const { c } = useApp();
  const player = usePlayer();
  const color = m.mine ? c.onBrand : c.text;
  const uri = m.local?.uri ?? media(m.file);
  const key = `message:${m.id}`;
  const playing = player.track?.key === key && player.playing;
  return (
    <View style={{ flexDirection: 'row', justifyContent: m.mine ? 'flex-end' : 'flex-start', gap: 8, marginTop: head ? 8 : 0 }}>
      {!m.mine && (head ? <Avatar uri={m.author.photo} name={m.author.name} size={34} /> : <View style={{ width: 34 }} />)}
      <Pressable onLongPress={onHold} onPress={m.failed ? onHold : undefined} delayLongPress={300} accessibilityHint="Appui long pour les options" style={{ maxWidth: '80%', borderRadius: 18, paddingHorizontal: 14, paddingVertical: 9, gap: 4, backgroundColor: m.mine ? c.brand : c.card, borderWidth: m.mentions_me ? 2 : m.mine ? 0 : 1, borderColor: m.mentions_me ? c.gold : c.line, opacity: m.local || typeof m.id === 'string' ? 0.75 : 1 }}>
        {!m.mine && head && <Txt size={13} bold color={c.accent}>{m.author.name}</Txt>}
        {m.reply_to && !m.removed && <View style={{ borderLeftWidth: 3, borderColor: m.mine ? c.onBrand : c.brand, paddingLeft: 8, opacity: 0.85 }}><Txt size={12} bold color={color}>{m.reply_to.author}</Txt><Txt size={13} color={color} numberOfLines={2}>{m.reply_to.text}</Txt></View>}
        {m.removed && <Txt size={15} color={m.mine ? c.onBrand : c.muted} style={{ fontStyle: 'italic' }}>Message supprimé</Txt>}
        {!m.removed && uri && m.type === 'image' && <Pressable accessibilityRole="imagebutton" accessibilityLabel="Agrandir la photo" onPress={() => onPhoto(uri)} onLongPress={onHold}><Image source={{ uri }} style={{ width: 220, height: 220, borderRadius: 12 }} /></Pressable>}
        {!m.removed && uri && m.type === 'audio' && <Pressable accessibilityRole="button" accessibilityLabel={playing ? 'Pause' : 'Écouter la note vocale'} onLongPress={onHold} onPress={() => (player.track?.key === key ? player.toggle() : player.play([{ key, type: 'voice', id: 0, title: `Note vocale de ${m.author.name}`, url: uri }]))} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 44 }}><Icon name={playing ? 'pause-circle' : 'play-circle'} size={38} color={color} /><Txt size={15} color={color}>Note vocale</Txt></Pressable>}
        {!m.removed && uri && m.type === 'document' && <Pressable accessibilityRole="link" onLongPress={onHold} onPress={() => Linking.openURL(uri)} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, minHeight: 44 }}><Icon name="document-text" color={color} /><View style={{ flexShrink: 1 }}><Txt size={15} bold color={color} numberOfLines={2}>{m.file_name}</Txt>{!!m.size && <Txt size={12} color={color}>{megabytes(m.size)}</Txt>}</View></Pressable>}
        {!!m.body && !m.removed && <Txt color={color}>{m.body}</Txt>}
        <View style={{ flexDirection: 'row', alignSelf: 'flex-end', alignItems: 'center', gap: 4 }}>{m.pinned && <Icon name="pin" size={12} color={color} />}<Txt size={11} color={m.mine ? c.onBrand : c.muted} style={{ opacity: 0.85 }}>{m.failed ? 'Non envoyé, toucher' : time(m.created_at)}</Txt>{m.mine && !m.removed && <Icon name={m.failed ? 'alert-circle' : typeof m.id === 'string' ? 'time-outline' : m.read_by ? 'checkmark-done' : 'checkmark'} size={14} color={color} />}</View>
      </Pressable>
    </View>
  );
}, (a, b) => a.m === b.m && a.head === b.head);

const VOICE = { ...RecordingPresets.HIGH_QUALITY, numberOfChannels: 1, sampleRate: 22050, bitRate: 32000 };
function Composer({ groupId, reply, onCancelReply, onSend }: { groupId: number; reply: Msg | null; onCancelReply: () => void; onSend: (body: string, mentions: number[], type?: string, file?: LocalFile) => void }) {
  const { c, prefs, fail, say, session } = useApp();
  const player = usePlayer();
  const recorder = useAudioRecorder(VOICE);
  const [text, setText] = useState('');
  const [mentions, setMentions] = useState<{ id: number; name: string }[]>([]);
  const [seconds, setSeconds] = useState<number | null>(null);
  const [attach, setAttach] = useState(false);
  const people = useFetch<any[]>(`groups/${groupId}/participants`);
  const word = /(?:^|\s)@([^@\n]{0,30})$/.exec(text)?.[1];
  const found = useMemo(() => (word === undefined ? [] : (people.data ?? []).filter((p) => p.user_id !== session?.user.id && p.name.toLowerCase().includes(word.toLowerCase()) && !mentions.some((m) => m.id === p.user_id)).slice(0, 5)), [word, people.data, mentions, session]);
  const recording = seconds !== null;
  useEffect(() => { if (!recording) return; const start = Date.now(); const t = setInterval(() => setSeconds(Math.floor((Date.now() - start) / 1000)), 500); return () => clearInterval(t); }, [recording]);

  const submit = () => { const body = text.trim(); if (!body) return; onSend(body, mentions.filter((m) => body.includes(`@${m.name}`)).map((m) => m.id)); setText(''); setMentions([]); };
  const record = async () => {
    try {
      if (!(await requestRecordingPermissionsAsync()).granted) { say("Autorisez le micro dans les réglages du téléphone pour envoyer une note vocale.", true); return; }
      player.pause();
      await setAudioModeAsync({ allowsRecording: true, playsInSilentMode: true });
      await recorder.prepareToRecordAsync();
      recorder.record();
      setSeconds(0);
    } catch (e) { fail(e); }
  };
  const finish = async (keep: boolean) => {
    const length = seconds ?? 0;
    setSeconds(null);
    try {
      await recorder.stop();
      await setAudioModeAsync({ allowsRecording: false, playsInSilentMode: true, shouldPlayInBackground: true, interruptionMode: 'doNotMix' });
      if (!keep || !recorder.uri) return;
      if (length < 1) { say('Note vocale trop courte.', true); return; }
      const ext = Platform.OS === 'web' ? 'webm' : 'm4a';
      onSend('', [], 'audio', { uri: recorder.uri, name: `note-vocale.${ext}`, type: Platform.OS === 'web' ? 'audio/webm' : 'audio/mp4' });
    } catch (e) { fail(e); }
  };
  const image = async () => {
    setAttach(false);
    const r = await ImagePicker.launchImageLibraryAsync({ mediaTypes: 'images', quality: 0.6 });
    if (!r.canceled) onSend(text.trim(), [], 'image', { uri: r.assets[0].uri, name: r.assets[0].fileName ?? 'photo.jpg', type: r.assets[0].mimeType ?? 'image/jpeg' });
    if (!r.canceled) setText('');
  };
  const file = async () => {
    setAttach(false);
    const r = await DocumentPicker.getDocumentAsync({ copyToCacheDirectory: true });
    if (r.canceled) return;
    const a = r.assets[0];
    if ((a.size ?? 0) > 30 * 1048576) { say('Le document dépasse 30 Mo.', true); return; }
    onSend('', [], 'document', { uri: a.uri, name: a.name, type: a.mimeType ?? 'application/octet-stream' });
  };
  if (recording) return <View style={{ flexDirection: 'row', alignItems: 'center', padding: 8, gap: 8 }}><IconBtn icon="trash-outline" color={c.danger} label="Annuler l'enregistrement" onPress={() => finish(false)} /><View style={{ width: 12, height: 12, borderRadius: 6, backgroundColor: c.danger }} /><Txt bold style={{ flex: 1 }}>Enregistrement {clock(seconds!)}</Txt><Btn small icon="send" label="Envoyer" onPress={() => finish(true)} /></View>;
  return (
    <View>
      {found.length > 0 && <View style={{ paddingHorizontal: 12 }}>{found.map((p) => <Pressable key={p.user_id} accessibilityRole="button" onPress={() => { setText(text.replace(/@[^@\n]{0,30}$/, `@${p.name} `)); setMentions([...mentions, { id: p.user_id, name: p.name }]); }} style={{ minHeight: 44, justifyContent: 'center' }}><Txt bold>{p.name}</Txt></Pressable>)}</View>}
      {reply && <View style={{ flexDirection: 'row', alignItems: 'center', paddingLeft: 14, borderLeftWidth: 4, borderColor: c.brand }}><View style={{ flex: 1 }}><Txt size={13} bold color={c.accent}>Réponse à {reply.author.name}</Txt><Txt size={13} muted numberOfLines={1}>{reply.body || 'Pièce jointe'}</Txt></View><IconBtn icon="close" size={20} label="Annuler la réponse" onPress={onCancelReply} /></View>}
      <View style={{ flexDirection: 'row', alignItems: 'flex-end', padding: 6 }}>
        <IconBtn icon="add-circle-outline" size={28} color={c.accent} label="Joindre une image ou un document" onPress={() => setAttach(true)} />
        <TextInput value={text} onChangeText={setText} multiline maxLength={4000} placeholder="Message" accessibilityLabel="Message" placeholderTextColor={c.muted} style={{ flex: 1, minWidth: 0, minHeight: 44, maxHeight: 130, borderRadius: 22, borderWidth: 1, borderColor: c.line, backgroundColor: c.field, color: c.text, fontSize: 16 * prefs.size, paddingHorizontal: 16, paddingVertical: 10 }} />
        {text.trim() ? <IconBtn icon="send" color={c.accent} label="Envoyer" onPress={submit} /> : <IconBtn icon="mic" color={c.accent} label="Enregistrer une note vocale" onPress={record} />}
      </View>
      {attach && <Sheet title="Envoyer" onClose={() => setAttach(false)}><Line icon="image-outline" title="Une photo" onPress={image} /><Line icon="document-outline" title="Un document" subtitle="PDF, Word, Excel… 30 Mo maximum" onPress={file} /></Sheet>}
    </View>
  );
}

function SearchMessages({ base, onClose }: { base: string; onClose: () => void }) {
  const [search, setSearch] = useState('');
  const { data, loading } = useFetch(search.length > 1 ? query(base, { search }) : null, false);
  const rows: Msg[] = [...(data?.messages ?? [])].reverse();
  return <Sheet title="Rechercher" onClose={onClose}><Search value={search} onChange={setSearch} placeholder="Un mot de la discussion" />{search.length > 1 && !rows.length && <Empty text="Aucun message trouvé." loading={loading} />}{rows.map((m) => <Card key={m.id}><Txt size={13} muted>{m.author.name} · {ago(m.created_at)}</Txt><Txt>{m.body}</Txt></Card>)}</Sheet>;
}

function People({ group, onClose }: { group: any; onClose: () => void }) {
  const { c, fail, session, say } = useApp();
  const list = useFetch<any[]>(`groups/${group.id}/participants`);
  const [target, setTarget] = useState<any>(null);
  const [reason, setReason] = useState('');
  const act = async (p: any, action: string, days?: number) => { try { await api('POST', `groups/${group.id}/participants/${p.user_id}`, { action, days, reason: reason || undefined }); setTarget(null); setReason(''); say("C'est fait."); list.reload(); } catch (e) { fail(e); } };
  if (target) return (
    <Sheet title={target.name} onClose={() => setTarget(null)}>
      {target.warnings > 0 && <Badge tone="gold" text={`${target.warnings} avertissement${target.warnings > 1 ? 's' : ''}`} />}
      {target.status === 'banned' ? <Btn label="Réintégrer" onPress={() => act(target, 'restore')} /> : <><Field label="Motif, communiqué à la personne" value={reason} onChangeText={setReason} maxLength={250} /><Btn kind="plain" label="Avertir" onPress={() => act(target, 'warn')} />{target.suspended_until && new Date(target.suspended_until) > new Date() ? <Btn kind="plain" label="Lever la suspension" onPress={() => act(target, 'restore')} /> : <Btn kind="plain" label="Suspendre 7 jours" onPress={() => act(target, 'suspend', 7)} />}<Btn kind="danger" label="Exclure du groupe" onPress={() => act(target, 'ban')} /></>}
    </Sheet>
  );
  return (
    <Sheet title="Participants" onClose={onClose}>
      {!list.data && <Empty text="" loading={list.loading} error={list.error} retry={list.reload} />}
      {[...(list.data ?? [])].sort((a, b) => Number(b.status === 'requested') - Number(a.status === 'requested')).map((p) => p.status === 'requested' ? <Card key={p.user_id} style={{ gap: 10 }}><Txt bold>{p.name} demande l'accès</Txt><View style={{ flexDirection: 'row', gap: 8 }}><Btn small style={{ flex: 1 }} label="Accepter" onPress={() => act(p, 'approve')} /><Btn small style={{ flex: 1 }} kind="danger" label="Refuser" onPress={() => act(p, 'reject')} /></View></Card>
        : <Line key={p.user_id} left={<Avatar name={p.name} size={40} />} title={p.name} subtitle={p.is_moderator ? 'Modérateur' : p.status === 'banned' ? 'Exclu' : p.status === 'invited' ? 'Invité' : undefined} onPress={group.is_moderator && !p.is_moderator && p.status !== 'invited' && p.user_id !== session?.user.id ? () => setTarget(p) : undefined} right={group.is_moderator && !p.is_moderator && p.status !== 'invited' ? <Icon name="ellipsis-horizontal" color={c.muted} /> : <View />} />)}
    </Sheet>
  );
}
