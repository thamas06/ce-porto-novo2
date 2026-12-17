import { useNavigation } from '@react-navigation/native';
import { useKeepAwake } from 'expo-keep-awake';
import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useApp, useFetch } from '../app';
import { clock } from '../dates';
import { usePlayer, useProgress } from '../player';
import { Chips, Icon, IconBtn, Sheet, Txt } from '../ui';
import { Cover, DownloadBtn, FavoriteBtn } from './library';

export function MiniPlayer() {
  const nav = useNavigation<any>();
  const { c } = useApp();
  const p = usePlayer();
  if (!p.track) return null;
  return (
    <View style={{ backgroundColor: c.card, borderTopWidth: 1, borderColor: c.line }}><Bar thin />
      <View style={{ flexDirection: 'row', alignItems: 'center', paddingLeft: 12 }}>
        <Pressable accessibilityRole="button" accessibilityLabel={`Ouvrir le lecteur : ${p.track.title}`} onPress={() => nav.navigate('Player')} style={{ flex: 1, flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 8 }}><Cover uri={p.track.cover} icon="musical-notes" size={42} /><View style={{ flex: 1 }}><Txt size={15} bold numberOfLines={1}>{p.track.title}</Txt><Txt size={12} muted numberOfLines={1}>{p.loading ? 'Chargement…' : p.track.subtitle}</Txt></View></Pressable>
        <IconBtn icon={p.playing ? 'pause' : 'play'} label={p.playing ? 'Pause' : 'Lecture'} color={c.accent} onPress={p.toggle} /><IconBtn icon="close" label="Arrêter la lecture" onPress={p.stop} />
      </View>
    </View>
  );
}

function Bar({ thin }: { thin?: boolean }) {
  const { c } = useApp();
  const { seek } = usePlayer();
  const { position, duration } = useProgress();
  const width = useRef(1);
  const percent = `${duration ? Math.min(100, (position / duration) * 100) : 0}%` as const;
  if (thin) return <View style={{ height: 3, backgroundColor: c.line }}><View style={{ height: 3, width: percent, backgroundColor: c.brand }} /></View>;
  const at = (e: any) => { if (duration) seek((Math.min(width.current, Math.max(0, e.nativeEvent.locationX)) / width.current) * duration); };
  return (
    <View>
      <View onLayout={(e) => { width.current = e.nativeEvent.layout.width || 1; }} accessible accessibilityRole="adjustable" accessibilityLabel="Position" accessibilityValue={{ text: `${clock(position)} sur ${clock(duration)}` }} accessibilityActions={[{ name: 'increment' }, { name: 'decrement' }]} onAccessibilityAction={(e) => seek(position + (e.nativeEvent.actionName === 'increment' ? 15 : -15))}
        onStartShouldSetResponder={() => true} onMoveShouldSetResponder={() => true} onResponderGrant={at} onResponderRelease={at} style={{ height: 36, justifyContent: 'center' }}>
        <View pointerEvents="none" style={{ height: 6, borderRadius: 3, backgroundColor: c.line }}><View style={{ height: 6, borderRadius: 3, width: percent, backgroundColor: c.brand }} /></View>
      </View>
      <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}><Txt size={13} muted>{clock(position)}</Txt><Txt size={13} muted>{clock(duration)}</Txt></View>
    </View>
  );
}

function Lyrics({ text }: { text: string }) {
  const { c } = useApp();
  const { seek } = usePlayer();
  const { position, duration } = useProgress();
  const scroll = useRef<React.ComponentRef<typeof ScrollView>>(null);
  const tops = useRef<Record<number, number>>({});
  const size = useRef({ view: 0, content: 0 });
  const [follow, setFollow] = useState(true);
  const lines = useMemo(() => text.split('\n').map((l) => { const m = /^\[(\d+):(\d+(?:\.\d+)?)\]\s*(.*)$/.exec(l); return m ? { at: Number(m[1]) * 60 + Number(m[2]), text: m[3] } : { at: null, text: l }; }), [text]);
  const synced = lines.some((l) => l.at !== null);
  const active = synced ? lines.reduce((found, l, i) => (l.at !== null && l.at <= position + 0.2 ? i : found), -1) : -1;
  // Paroles minutées : on suit la ligne. Sinon, le texte défile au rythme du chant.
  const target = synced ? (tops.current[active] ?? 0) - size.current.view / 3 : duration ? (position / duration) * size.current.content - size.current.view / 2 : 0;
  const step = synced ? active : Math.floor(position / 2);
  useEffect(() => { if (follow) scroll.current?.scrollTo({ y: Math.max(0, target), animated: true }); }, [step, follow]); // eslint-disable-line react-hooks/exhaustive-deps
  return (
    <View style={{ flex: 1 }}>
      <ScrollView ref={scroll} onScrollBeginDrag={() => setFollow(false)} onLayout={(e) => { size.current.view = e.nativeEvent.layout.height; }} onContentSizeChange={(_, h) => { size.current.content = h; }} contentContainerStyle={{ paddingVertical: 24, gap: 6 }}>
        {lines.map((l, i) => <Pressable key={i} disabled={l.at === null} onLayout={(e) => { tops.current[i] = e.nativeEvent.layout.y; }} onPress={() => seek(l.at!)}><Txt size={22} bold={synced ? i === active : false} color={!synced || i === active ? c.text : c.muted} style={{ textAlign: 'center' }}>{l.text || ' '}</Txt></Pressable>)}
      </ScrollView>
      {!follow && <Pressable accessibilityRole="button" onPress={() => setFollow(true)} style={{ alignSelf: 'center', padding: 10 }}><Txt bold color={c.accent}>Suivre le chant</Txt></Pressable>}
    </View>
  );
}

export function PlayerScreen() {
  useKeepAwake();
  const nav = useNavigation<any>();
  const { c } = useApp();
  const p = usePlayer();
  const { position } = useProgress();
  const inset = useSafeAreaInsets();
  const [lyrics, setLyrics] = useState(true);
  const [speed, setSpeed] = useState(false);
  const t = p.track;
  const song = t?.type === 'song';
  const item = useFetch(t && t.type !== 'voice' ? `${t.type}s/${t.id}` : null).data;
  useEffect(() => { if (!t) nav.goBack(); }, [t, nav]);
  if (!t) return null;
  const text = song ? t.lyrics : null;
  return (
    <View style={{ flex: 1, backgroundColor: c.bg, paddingTop: inset.top + 4, paddingBottom: inset.bottom + 12, paddingHorizontal: 20, width: '100%', maxWidth: 720, alignSelf: 'center' }}>
      <View style={{ flexDirection: 'row', alignItems: 'center' }}><IconBtn icon="chevron-down" label="Fermer le lecteur" onPress={() => nav.goBack()} /><View style={{ flex: 1 }} />{text && <IconBtn icon={lyrics ? 'image-outline' : 'text'} label={lyrics ? 'Masquer les paroles' : 'Afficher les paroles'} onPress={() => setLyrics(!lyrics)} />}{item && t.type !== 'voice' && <><FavoriteBtn type={t.type} item={item} /><DownloadBtn type={t.type} item={item} /></>}</View>
      {text && lyrics ? <Lyrics key={t.key} text={text} /> : <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center' }}><Cover uri={t.cover} icon={song ? 'musical-notes' : 'headset'} size={230} /></View>}
      <View style={{ gap: 8 }}>
        <View><Txt size={21} bold numberOfLines={2} style={{ textAlign: 'center' }}>{t.title}</Txt><Txt muted numberOfLines={1} style={{ textAlign: 'center' }}>{p.loading ? 'Chargement…' : t.subtitle ?? ' '}</Txt></View>
        <Bar />
        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
          {song ? <IconBtn icon="shuffle" label={p.shuffle ? 'Lecture aléatoire activée' : 'Lecture aléatoire'} color={p.shuffle ? c.accent : c.muted} onPress={p.toggleShuffle} /> : <Pressable accessibilityRole="button" accessibilityLabel={`Vitesse ${p.rate}`} onPress={() => setSpeed(true)} style={{ minWidth: 44, minHeight: 44, justifyContent: 'center' }}><Txt bold color={c.accent} style={{ textAlign: 'center' }}>{String(p.rate).replace('.', ',')}x</Txt></Pressable>}
          {song ? <IconBtn icon="play-skip-back" size={30} label="Précédent" color={c.text} onPress={p.previous} /> : <IconBtn icon="play-back" size={30} label="Reculer de 15 secondes" color={c.text} onPress={() => p.seek(position - 15)} />}
          <Pressable accessibilityRole="button" accessibilityLabel={p.playing ? 'Pause' : 'Lecture'} onPress={p.toggle} style={{ width: 72, height: 72, borderRadius: 36, backgroundColor: c.brand, alignItems: 'center', justifyContent: 'center' }}><Icon name={p.playing ? 'pause' : 'play'} size={34} color={c.onBrand} /></Pressable>
          {song ? <IconBtn icon="play-skip-forward" size={30} label="Suivant" color={c.text} onPress={p.next} /> : <IconBtn icon="play-forward" size={30} label="Avancer de 30 secondes" color={c.text} onPress={() => p.seek(position + 30)} />}
          {song ? <View><IconBtn icon="repeat" label={{ none: 'Répétition désactivée', all: 'Répéter la liste', one: 'Répéter ce chant' }[p.repeat]} color={p.repeat === 'none' ? c.muted : c.accent} onPress={p.cycleRepeat} />{p.repeat === 'one' && <View pointerEvents="none" style={{ position: 'absolute', right: 4, top: 2 }}><Txt size={11} bold color={c.accent}>1</Txt></View>}</View> : <View style={{ width: 44 }} />}
        </View>
      </View>
      {speed && <Sheet title="Vitesse de lecture" onClose={() => setSpeed(false)}><Chips items={[0.75, 1, 1.25, 1.5, 1.75, 2].map((r) => [r, `${String(r).replace('.', ',')}x`] as [number, string])} value={p.rate} onChange={(r) => { p.setRate(r); setSpeed(false); }} /></Sheet>}
    </View>
  );
}
