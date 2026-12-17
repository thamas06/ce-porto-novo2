import { useNavigation } from '@react-navigation/native';
import * as ImagePicker from 'expo-image-picker';
import React, { useState } from 'react';
import { Pressable, View } from 'react-native';
import { api, upload } from '../api';
import { useApp, useFetch } from '../app';
import { ago, parseDate, shortDate } from '../dates';
import { useDownloads } from '../downloads';
import { Avatar, Badge, Btn, Card, Chips, DateField, Empty, Field, Icon, Line, Page, Toggle, Txt } from '../ui';
import { megabytes } from './library';

/** Exécute une action du profil ; l'API renvoie toujours la session à jour. */
function useSave() {
  const { accept, fail, say } = useApp();
  const [busy, setBusy] = useState(false);
  return { busy, run: async (action: () => Promise<any>, message?: string) => { setBusy(true); try { const d = await action(); if (d?.user) accept(d); if (message) say(message); return true; } catch (e) { fail(e); return false; } finally { setBusy(false); } } };
}

export function ProfileScreen() {
  const nav = useNavigation<any>();
  const { session, c, setPrefs, signOut, ask, active } = useApp();
  const save = useSave();
  const downloads = Object.values(useDownloads().items);
  if (!session) return <Page top><Txt size={26} bold>Profil</Txt><Txt muted>Vous naviguez en invité. Avec un compte, vous retrouvez la bibliothèque, l'annuaire et les discussions.</Txt><Btn label="Se connecter ou créer un compte" onPress={() => setPrefs({ guest: false })} /><Card><Line icon="text-outline" title="Affichage" subtitle="Taille du texte, mode sombre" onPress={() => nav.navigate('Display')} /></Card></Page>;
  const { user, member } = session;
  const photo = async () => {
    const r = await ImagePicker.launchImageLibraryAsync({ mediaTypes: 'images', allowsEditing: true, aspect: [1, 1], quality: 0.7 });
    if (!r.canceled) save.run(() => upload('me/photo', 'photo', { uri: r.assets[0].uri, name: 'photo.jpg', type: r.assets[0].mimeType ?? 'image/jpeg' }), 'Photo mise à jour.');
  };
  const deletion = () => user.deletion_requested_at ? save.run(() => api('POST', 'me/deletion', { cancel: true }), 'Demande annulée.')
    : ask({ title: 'Demander la suppression de vos données ?', message: "Un responsable traitera votre demande : votre compte, votre fiche et vos messages seront effacés définitivement.", choices: [{ label: 'Envoyer la demande', danger: true, onPress: () => save.run(() => api('POST', 'me/deletion'), 'Demande envoyée.') }] });
  return (
    <Page top>
      <View style={{ alignItems: 'center', gap: 8 }}>
        <Pressable accessibilityRole="button" accessibilityLabel="Changer ma photo" disabled={!member || save.busy} onPress={photo}><Avatar uri={member?.photo} name={user.name} size={104} /><View style={{ position: 'absolute', right: 0, bottom: 0, width: 36, height: 36, borderRadius: 18, backgroundColor: c.brand, alignItems: 'center', justifyContent: 'center' }}><Icon name="camera" size={18} color={c.onBrand} /></View></Pressable>
        <Txt size={22} bold>{user.name}</Txt><Badge center text={user.status === 'pending' ? 'Invité, en attente de validation' : user.role_label} tone={user.status === 'pending' ? 'gold' : 'soft'} />
      </View>
      <Card>{member && <><Line icon="person-outline" title="Modifier ma fiche" onPress={() => nav.navigate('EditProfile')} /><Line icon="eye-off-outline" title="Confidentialité" subtitle="Ce que les autres membres voient" onPress={() => nav.navigate('Privacy')} /></>}<Line icon="notifications-outline" title="Notifications" onPress={() => nav.navigate('Preferences')} /><Line icon="text-outline" title="Affichage" subtitle="Taille du texte, mode sombre" onPress={() => nav.navigate('Display')} /></Card>
      {active && <Card><Line icon="people-outline" title="Annuaire des membres" onPress={() => nav.navigate('Directory')} /><Line icon="gift-outline" title="Anniversaires" onPress={() => nav.navigate('Birthdays')} /><Line icon="book-outline" title="Versets précédents" onPress={() => nav.navigate('Verses')} /></Card>}
      <Card><Line icon="key-outline" title="Mot de passe" onPress={() => nav.navigate('Password')} /><Line icon="phone-portrait-outline" title="Appareils connectés" onPress={() => nav.navigate('Devices')} />{downloads.length > 0 && <Line icon="arrow-down-circle-outline" title="Téléchargements" subtitle={`${downloads.length} fichier${downloads.length > 1 ? 's' : ''}, ${megabytes(downloads.reduce((s, d) => s + d.size, 0))}`} />}<Line icon="trash-outline" danger title={user.deletion_requested_at ? 'Annuler ma demande de suppression' : 'Supprimer mes données'} subtitle={user.deletion_requested_at ? `Demandée le ${shortDate(user.deletion_requested_at)}` : undefined} onPress={deletion} /></Card>
      {user.is_leader && <Txt size={14} muted style={{ textAlign: 'center' }}>Responsable : publiez vos annonces et vos programmes depuis le site d'administration.</Txt>}
      <Btn kind="danger" icon="log-out-outline" label="Se déconnecter" onPress={() => ask({ title: 'Se déconnecter ?', message: downloads.length ? 'Les fichiers téléchargés seront retirés de ce téléphone.' : undefined, choices: [{ label: 'Se déconnecter', danger: true, onPress: signOut }] })} />
    </Page>
  );
}

const toFr = (iso?: string | null) => (iso ? shortDate(iso) : '');
export function EditProfileScreen() {
  const nav = useNavigation<any>();
  const { session, say } = useApp();
  const options = useFetch(session?.user.status === 'active' ? 'members/options' : null);
  const save = useSave();
  const m = session!.member;
  const [f, setF] = useState<Record<string, string>>(() => ({ ...Object.fromEntries(['last_name', 'first_names', 'gender', 'marital_status', 'profession', 'bio', 'phone', 'email', 'address'].map((k) => [k, m[k] ?? ''])), birth_date: toFr(m.birth_date), joined_at: toFr(m.joined_at), baptized_at: toFr(m.baptized_at) }));
  const set = (k: string) => (v: string) => setF((p) => ({ ...p, [k]: v }));
  const submit = async () => {
    const dates: Record<string, string | null> = {};
    for (const k of ['birth_date', 'joined_at', 'baptized_at']) {
      dates[k] = f[k] ? parseDate(f[k]) : null;
      if (f[k] && !dates[k]) { say('Vérifiez les dates, au format JJ/MM/AAAA.', true); return; }
    }
    if (await save.run(() => api('PUT', 'me', { ...Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v.trim() || null])), ...dates }), 'Fiche enregistrée.')) nav.goBack();
  };
  const marital = options.data?.marital ?? { single: 'Célibataire', engaged: 'Fiancé(e)', married: 'Marié(e)', widowed: 'Veuf/Veuve', divorced: 'Divorcé(e)' };
  return (
    <Page>
      <Field label="Nom" value={f.last_name} onChangeText={set('last_name')} /><Field label="Prénom(s)" value={f.first_names} onChangeText={set('first_names')} /><DateField label="Date de naissance" value={f.birth_date} onChange={set('birth_date')} />
      <View style={{ gap: 6 }}><Txt size={15} bold>Sexe</Txt><Chips items={[['male', 'Homme'], ['female', 'Femme']]} value={f.gender} onChange={set('gender')} /></View>
      <View style={{ gap: 6 }}><Txt size={15} bold>Situation matrimoniale (facultatif)</Txt><Chips items={[['', 'Non précisée'], ...(Object.entries(marital) as [string, string][])]} value={f.marital_status} onChange={set('marital_status')} /></View>
      <Field label="Profession" value={f.profession} onChangeText={set('profession')} /><Field label="Téléphone / WhatsApp" value={f.phone} onChangeText={set('phone')} keyboardType="phone-pad" /><Field label="E-mail" value={f.email} onChangeText={set('email')} keyboardType="email-address" autoCapitalize="none" /><Field label="Adresse / quartier" value={f.address} onChangeText={set('address')} />
      <DateField label="Date d'adhésion" value={f.joined_at} onChange={set('joined_at')} /><DateField label="Date de baptême" value={f.baptized_at} onChange={set('baptized_at')} />
      <Field label="Présentation" value={f.bio} onChangeText={set('bio')} multiline maxLength={300} style={{ minHeight: 100 }} help={`${f.bio.length}/300`} />
      <Txt size={13} muted>Votre numéro et votre e-mail de connexion ne changent pas ici.</Txt><Btn label="Enregistrer" busy={save.busy} onPress={submit} />
    </Page>
  );
}

const card = (m: any) => Object.fromEntries(['last_name', 'first_names', 'birth_date', 'gender', 'marital_status', 'profession', 'bio', 'phone', 'email', 'address', 'joined_at', 'baptized_at'].map((k) => [k, m[k]]));
export function PrivacyScreen() {
  const { session } = useApp();
  const save = useSave();
  const m = session!.member;
  const put = (data: object) => { if (!save.busy) save.run(() => api('PUT', 'me', { ...card(m), ...data })); };
  return (
    <Page><Txt muted>Les responsables de l'église voient toujours votre fiche complète. Choisissez ce que voient les autres membres.</Txt>
      <Card>{Object.entries(session!.hideable).map(([k, label]) => <Toggle key={k} label={label} value={!m.hidden_fields.includes(k)} onChange={(v) => put({ hidden_fields: v ? m.hidden_fields.filter((x: string) => x !== k) : [...m.hidden_fields, k] })} />)}</Card>
      <Card><Toggle label="Message d'anniversaire de l'église" value={m.birthday_message} onChange={(birthday_message) => put({ birthday_message })} /></Card>
    </Page>
  );
}
export function PreferencesScreen() {
  const { session } = useApp();
  const save = useSave();
  return <Page><Txt muted>Choisissez ce que vous voulez recevoir sur ce téléphone.</Txt><Card>{Object.entries(session!.user.notifications as Record<string, { label: string; enabled: boolean }>).map(([k, n]) => <Toggle key={k} label={n.label} value={n.enabled} onChange={(v) => save.run(() => api('PUT', 'me/preferences', { notifications: { [k]: v } }))} />)}</Card></Page>;
}
export function DisplayScreen() {
  const { prefs, setPrefs } = useApp();
  return <Page><Card style={{ gap: 12 }}><Txt bold>Taille du texte</Txt><Chips items={[[0.9, 'Petit'], [1, 'Normal'], [1.2, 'Grand'], [1.4, 'Très grand']]} value={prefs.size} onChange={(size) => setPrefs({ size })} /><Txt size={18}>« L'Éternel est mon berger : je ne manquerai de rien. »</Txt></Card><Card style={{ gap: 12 }}><Txt bold>Couleurs</Txt><Chips items={[['auto', 'Comme le téléphone'], ['light', 'Clair'], ['dark', 'Sombre']]} value={prefs.theme} onChange={(theme) => setPrefs({ theme })} /></Card></Page>;
}
export function DevicesScreen() {
  const { fail, say } = useApp();
  const { data, loading, error, reload } = useFetch<any[]>('auth/sessions', false);
  return <Page refreshing={loading && !!data} onRefresh={reload}><Txt muted>Déconnectez un téléphone perdu ou que vous n'utilisez plus.</Txt>{!data ? <Empty text="" loading={loading} error={error} retry={reload} /> : data.map((s) => <Card key={s.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}><View style={{ flex: 1 }}><Txt bold>{s.device}</Txt><Txt size={14} muted>{s.current ? 'Cet appareil' : `Utilisé : ${ago(s.last_used_at)}`}</Txt></View>{!s.current && <Btn small kind="danger" label="Déconnecter" onPress={() => api('DELETE', `auth/sessions/${s.id}`).then(() => { say('Appareil déconnecté.'); reload(); }).catch(fail)} />}</Card>)}</Page>;
}
export function PasswordScreen() {
  const nav = useNavigation<any>();
  const save = useSave();
  const [f, setF] = useState({ current_password: '', password: '', password_confirmation: '' });
  const submit = async () => { if (await save.run(() => api('PUT', 'me/password', f), 'Mot de passe modifié.')) nav.goBack(); };
  return <Page><Field label="Mot de passe actuel" secureTextEntry value={f.current_password} onChangeText={(v) => setF({ ...f, current_password: v })} /><Field label="Nouveau mot de passe" secureTextEntry value={f.password} onChangeText={(v) => setF({ ...f, password: v })} help="Au moins 6 caractères" /><Field label="Confirmer" secureTextEntry value={f.password_confirmation} onChangeText={(v) => setF({ ...f, password_confirmation: v })} error={f.password_confirmation && f.password !== f.password_confirmation ? 'Les deux mots de passe sont différents.' : undefined} /><Btn label="Enregistrer" busy={save.busy} disabled={!f.current_password || f.password.length < 6 || f.password !== f.password_confirmation} onPress={submit} /><Txt size={14} muted>Vos autres appareils seront déconnectés. Mot de passe oublié ? Déconnectez-vous puis demandez un code.</Txt></Page>;
}
