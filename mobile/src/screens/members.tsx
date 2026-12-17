import { useNavigation } from '@react-navigation/native';
import React, { useState } from 'react';
import { Linking, View } from 'react-native';
import { query } from '../api';
import { useApp, useFetch, usePaged } from '../app';
import { capital, dayKey, MONTHS, shortDate } from '../dates';
import { Avatar, Badge, Btn, Card, Chips, Empty, Field, IconBtn, Line, List, Page, Search, Sheet, Txt } from '../ui';

const none = { profession: '', address: '', age_min: '', age_max: '', department_id: '' as number | '' };
export function DirectoryScreen() {
  const nav = useNavigation<any>();
  const [search, setSearch] = useState('');
  const [filters, setFilters] = useState(none);
  const [draft, setDraft] = useState<typeof none | null>(null);
  const options = useFetch('members/options');
  const count = Object.values(filters).filter((v) => v !== '').length;
  const list = usePaged(query('members', { search, ...filters }), !search && !count);
  return (
    <View style={{ flex: 1 }}>
      <List list={list} empty="Aucun membre trouvé." icon="people-outline"
        header={<View style={{ gap: 10 }}><Search value={search} onChange={setSearch} placeholder="Chercher un nom" /><View style={{ flexDirection: 'row', gap: 8 }}><Btn small kind="plain" icon="options-outline" label={count ? `Filtres (${count})` : 'Filtres'} onPress={() => setDraft(filters)} />{count > 0 && <Btn small kind="plain" label="Effacer" onPress={() => setFilters(none)} />}</View></View>}
        render={(m) => <Card onPress={() => nav.navigate('Member', { id: m.id })} label={m.name} style={{ flexDirection: 'row', alignItems: 'center', gap: 14, padding: 12 }}><Avatar uri={m.photo} name={m.name} size={52} /><View style={{ flex: 1 }}><Txt size={17} bold>{m.name}</Txt><Txt size={14} muted>{[m.profession, m.age && `${m.age} ans`, m.address].filter(Boolean).join(' · ')}</Txt></View></Card>} />
      {draft && (
        <Sheet title="Filtrer l'annuaire" onClose={() => setDraft(null)}>
          <Field label="Profession" value={draft.profession} onChangeText={(profession) => setDraft({ ...draft, profession })} placeholder="Maçon, infirmière…" /><Field label="Quartier" value={draft.address} onChangeText={(address) => setDraft({ ...draft, address })} />
          <View style={{ flexDirection: 'row', gap: 10 }}>{([['age_min', 'Âge min.'], ['age_max', 'Âge max.']] as const).map(([k, l]) => <View key={k} style={{ flex: 1 }}><Field label={l} value={draft[k]} keyboardType="number-pad" maxLength={3} onChangeText={(v) => setDraft({ ...draft, [k]: v.replace(/\D/g, '') })} /></View>)}</View>
          <Txt size={15} bold>Département</Txt><Chips<number | ''> items={[['', 'Tous'], ...(options.data?.departments ?? []).map((d: any) => [d.id, d.name] as [number, string])]} value={draft.department_id} onChange={(department_id) => setDraft({ ...draft, department_id })} />
          <Btn label="Afficher" onPress={() => { setFilters(draft); setDraft(null); }} />
        </Sheet>
      )}
    </View>
  );
}

export function MemberScreen({ route }: any) {
  const { data: m, loading, error, reload } = useFetch(`members/${route.params.id}`);
  if (!m) return <Page><Empty text="" loading={loading} error={error} retry={reload} /></Page>;
  const [mm, dd] = (m.birthday ?? '').split('-').map(Number);
  const rows = ([['Âge', m.age && `${m.age} ans`], ['Anniversaire', mm && `${dd} ${MONTHS[mm - 1]}`], ['Profession', m.profession], ['Situation', m.marital_label], ['Quartier', m.address], ['E-mail', m.email], ['Membre depuis', m.joined_at && shortDate(m.joined_at)], ['Baptême', m.baptized_at && shortDate(m.baptized_at)]] as [string, any][]).filter(([, v]) => v);
  return (
    <Page>
      <View style={{ alignItems: 'center', gap: 10 }}><Avatar uri={m.photo} name={m.name} size={112} /><Txt size={24} bold style={{ textAlign: 'center' }}>{m.name}</Txt>{!!m.bio && <Txt muted style={{ textAlign: 'center' }}>{m.bio}</Txt>}<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, justifyContent: 'center' }}>{m.departments.map((d: any) => <Badge key={d.id} text={d.name} />)}</View></View>
      {m.phone ? <View style={{ flexDirection: 'row', gap: 10 }}><Btn style={{ flex: 1 }} icon="call-outline" label="Appeler" onPress={() => Linking.openURL(`tel:${m.phone}`)} /><Btn style={{ flex: 1 }} kind="plain" icon="logo-whatsapp" label="WhatsApp" onPress={() => Linking.openURL(`https://wa.me/${m.phone.replace(/\D/g, '')}`)} /></View> : <Txt size={14} muted style={{ textAlign: 'center' }}>Cette personne n'affiche pas son numéro.</Txt>}
      <Card style={{ gap: 12 }}>{rows.map(([k, v]) => <View key={k}><Txt size={13} muted>{k}</Txt><Txt>{v}</Txt></View>)}</Card>
    </Page>
  );
}

export function BirthdaysScreen() {
  const nav = useNavigation<any>();
  const { c } = useApp();
  const [month, setMonth] = useState(Number(dayKey().slice(5, 7)));
  const { data, loading, error, reload } = useFetch<any[]>(`members/birthdays?month=${month}`);
  const move = (n: number) => setMonth(((month - 1 + n + 12) % 12) + 1);
  return (
    <Page refreshing={loading && !!data} onRefresh={reload}>
      <View style={{ flexDirection: 'row', alignItems: 'center' }}><IconBtn icon="chevron-back" label="Mois précédent" onPress={() => move(-1)} /><Txt size={18} bold style={{ flex: 1, textAlign: 'center' }}>{capital(MONTHS[month - 1])}</Txt><IconBtn icon="chevron-forward" label="Mois suivant" onPress={() => move(1)} /></View>
      {!data?.length ? <Empty text="Aucun anniversaire ce mois-ci." icon="gift-outline" loading={loading && !data} error={error} retry={reload} /> : <Card>{data.map((b) => <Line key={b.id} left={<><Txt size={20} bold color={c.accent} style={{ width: 30, textAlign: 'center' }}>{b.day}</Txt><Avatar uri={b.photo} name={b.name} /></>} title={b.name} subtitle={b.today ? "C'est aujourd'hui !" : `${b.age} ans`} onPress={() => nav.navigate('Member', { id: b.id })} />)}</Card>}
    </Page>
  );
}
