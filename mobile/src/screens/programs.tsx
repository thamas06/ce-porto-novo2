import * as Calendar from 'expo-calendar';
import React, { useState } from 'react';
import { Image, Platform, Pressable, View } from 'react-native';
import { useNavigation } from '@react-navigation/native';
import { media } from '../api';
import { useApp, useFetch } from '../app';
import { addDays, capital, dayKey, longDate, MONTHS, relativeDay, time, weekday } from '../dates';
import { shareText } from '../links';
import { Badge, Btn, Card, Empty, Icon, IconBtn, Page, Segments, Txt } from '../ui';

type View_ = 'day' | 'week' | 'month';
const lastDay = (month: string) => { const [y, m] = month.split('-').map(Number); return new Date(Date.UTC(y, m, 0)).getUTCDate(); };
const shiftMonth = (key: string, n: number) => { const [y, m] = key.split('-').map(Number); return new Date(Date.UTC(y, m - 1 + n, 1, 12)).toISOString().slice(0, 10); };

export function ProgramsScreen() {
  const nav = useNavigation<any>();
  const { c } = useApp();
  const [view, setView] = useState<View_>('week');
  const [day, setDay] = useState(dayKey());
  const month = day.slice(0, 7);
  const from = view === 'day' ? day : view === 'week' ? addDays(day, -weekday(day)) : `${month}-01`;
  const to = view === 'day' ? day : view === 'week' ? addDays(from, 6) : `${month}-${lastDay(month)}`;
  const list = useFetch(`programs?from=${from}&to=${to}`);
  const items: any[] = list.data?.data ?? [];
  const shown = view === 'month' ? items.filter((p) => dayKey(p.starts_at) === day) : items;
  const move = (n: number) => setDay(view === 'day' ? addDays(day, n) : view === 'week' ? addDays(day, 7 * n) : shiftMonth(day, n));
  const title = view === 'day' ? relativeDay(day) : view === 'week' ? `${Number(from.slice(8))} ${from.slice(5, 7) !== to.slice(5, 7) ? MONTHS[Number(from.slice(5, 7)) - 1].slice(0, 4) : ''} – ${Number(to.slice(8))} ${MONTHS[Number(to.slice(5, 7)) - 1]}`.replace('  ', ' ') : `${capital(MONTHS[Number(month.slice(5)) - 1])} ${month.slice(0, 4)}`;
  const cells = [...Array(weekday(`${month}-01`)).fill(null), ...Array.from({ length: lastDay(month) }, (_, i) => `${month}-${String(i + 1).padStart(2, '0')}`)];
  let previous = '';
  return (
    <Page top refreshing={list.loading && !!list.data} onRefresh={list.reload}>
      <Txt size={26} bold>Programmes</Txt>
      <Segments items={[['day', 'Jour'], ['week', 'Semaine'], ['month', 'Mois']]} value={view} onChange={setView} />
      <View style={{ flexDirection: 'row', alignItems: 'center' }}><IconBtn icon="chevron-back" label="Précédent" onPress={() => move(-1)} /><Pressable accessibilityRole="button" accessibilityHint="Revenir à aujourd'hui" onPress={() => setDay(dayKey())} style={{ flex: 1, minHeight: 44, justifyContent: 'center' }}><Txt size={17} bold style={{ textAlign: 'center' }}>{title}</Txt></Pressable><IconBtn icon="chevron-forward" label="Suivant" onPress={() => move(1)} /></View>
      {view === 'month' && <Card style={{ padding: 8 }}><View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>
        {['L', 'M', 'M', 'J', 'V', 'S', 'D'].map((d, i) => <Txt key={i} size={12} muted style={{ width: '14.28%', textAlign: 'center' }}>{d}</Txt>)}
        {cells.map((k, i) => { const n = k ? items.filter((p) => dayKey(p.starts_at) === k).length : 0; const on = k === day; return k ? <Pressable key={i} accessibilityRole="button" accessibilityLabel={`${longDate(k)}, ${n} programme${n > 1 ? 's' : ''}`} accessibilityState={{ selected: on }} onPress={() => setDay(k)} style={{ width: '14.28%', height: 46, alignItems: 'center', justifyContent: 'center', borderRadius: 12, backgroundColor: on ? c.brand : 'transparent' }}><Txt size={15} bold={on || k === dayKey()} color={on ? c.onBrand : k === dayKey() ? c.accent : c.text} maxFontSizeMultiplier={1}>{Number(k.slice(8))}</Txt><View style={{ width: 6, height: 6, borderRadius: 3, backgroundColor: n ? (on ? c.onBrand : c.gold) : 'transparent' }} /></Pressable> : <View key={i} style={{ width: '14.28%' }} />; })}
      </View></Card>}
      {!shown.length && <Empty text={view === 'week' ? 'Aucun programme cette semaine.' : 'Aucun programme ce jour.'} icon="calendar-outline" loading={list.loading && !list.data} error={list.data ? null : list.error} retry={list.reload} />}
      {shown.map((p) => { const key = dayKey(p.starts_at); const heading = key !== previous; previous = key; return (
        <React.Fragment key={`${p.id}${p.starts_at}`}>
          {heading && view !== 'day' && <Txt bold color={key === dayKey() ? c.accent : c.muted}>{relativeDay(p.starts_at)}</Txt>}
          <Card onPress={() => nav.navigate('Program', { id: p.id, occurrence: p })} style={{ flexDirection: 'row', gap: 14 }}><View style={{ minWidth: 52 }}><Txt bold color={c.accent}>{time(p.starts_at)}</Txt>{p.ends_at && <Txt size={13} muted>{time(p.ends_at)}</Txt>}</View><View style={{ flex: 1 }}><Txt size={17} bold>{p.title}</Txt><Txt size={14} muted>{[p.type_label, p.location, p.department].filter(Boolean).join(' · ')}</Txt></View></Card>
        </React.Fragment>
      ); })}
    </Page>
  );
}

export function ProgramScreen({ route }: any) {
  const { c, say, fail } = useApp();
  const occurrence = route.params.occurrence;
  const remote = useFetch(occurrence ? null : `programs/${route.params.id}`);
  const p = occurrence ?? remote.data;
  if (!p) return <Page><Empty text="" loading={remote.loading} error={remote.error} retry={remote.reload} /></Page>;
  const end = p.ends_at ?? new Date(new Date(p.starts_at).getTime() + 7200000).toISOString();
  const add = async () => {
    if (Platform.OS === 'web') { say("Disponible dans l'application installée sur le téléphone.", true); return; }
    try { await Calendar.createEventInCalendarAsync({ title: p.title, startDate: new Date(p.starts_at), endDate: new Date(end), location: p.location ?? undefined, notes: p.description ?? undefined, timeZone: 'Africa/Porto-Novo' }); } catch (e) { fail(e); }
  };
  const when = `${capital(longDate(p.starts_at))}, ${time(p.starts_at)}${p.ends_at ? ` – ${time(p.ends_at)}` : ''}`;
  return (
    <Page>
      {p.poster && <Image source={{ uri: media(p.poster) }} accessibilityLabel="Affiche" resizeMode="contain" style={{ width: '100%', height: 340, borderRadius: 16 }} />}
      <Badge text={p.type_label} /><Txt size={24} bold>{p.title}</Txt>
      <Card style={{ gap: 12 }}>{([['time-outline', when], ['repeat-outline', p.recurrence !== 'none' && p.recurrence_label], ['location-outline', p.location], ['people-outline', p.department]] as const).filter(([, t]) => t).map(([icon, t]) => <View key={icon} style={{ flexDirection: 'row', gap: 12 }}><Icon name={icon} color={c.accent} /><Txt style={{ flex: 1 }}>{t}</Txt></View>)}</Card>
      {!!p.description && <Txt size={17} selectable>{p.description}</Txt>}
      <Btn icon="calendar-outline" label="Ajouter à mon calendrier" onPress={add} />
      <Btn kind="plain" icon="share-social-outline" label="Partager" onPress={() => shareText([p.title, when, p.location].filter(Boolean).join('\n'), `program:${p.id}`)} />
    </Page>
  );
}
