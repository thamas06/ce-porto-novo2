import { useNavigation } from '@react-navigation/native';
import React, { useState } from 'react';
import { Image, View } from 'react-native';
import * as Device from 'expo-device';
import { api, media } from '../api';
import { useApp } from '../app';
import { parseDate } from '../dates';
import { Btn, Card, Chips, DateField, Field, Page, Toggle, Txt } from '../ui';

const device = () => [Device.manufacturer, Device.modelName].filter(Boolean).join(' ') || 'Téléphone';

export function WelcomeScreen() {
  const nav = useNavigation<any>();
  const { c, church, setPrefs } = useApp();
  return (
    <Page top>
      <View style={{ alignItems: 'center', gap: 14, paddingVertical: 56 }}>
        {church.logo ? <Image source={{ uri: media(church.logo) }} style={{ width: 104, height: 104, borderRadius: 26 }} /> : <View style={{ width: 104, height: 104, borderRadius: 26, backgroundColor: c.brand, alignItems: 'center', justifyContent: 'center' }}><View style={{ position: 'absolute', width: 12, height: 64, backgroundColor: '#fbbf24' }} /><View style={{ width: 42, height: 12, marginBottom: 18, backgroundColor: '#fbbf24' }} /></View>}
        <Txt size={28} bold style={{ textAlign: 'center' }}>{church.name}</Txt>
        <Txt size={18} muted style={{ textAlign: 'center' }}>{church.welcome || 'Bienvenue dans la famille'}</Txt>
      </View>
      <Btn label="Se connecter" onPress={() => nav.navigate('Login')} />
      <Btn label="Créer un compte" kind="plain" onPress={() => nav.navigate('Register')} />
      <Btn label="Continuer en invité" kind="plain" style={{ borderWidth: 0, backgroundColor: 'transparent' }} onPress={() => setPrefs({ guest: true })} />
    </Page>
  );
}

export function LoginScreen() {
  const nav = useNavigation<any>();
  const { signIn, fail, say } = useApp();
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState('');
  const run = async (name: string, action: () => Promise<void>) => { setBusy(name); try { await action(); } catch (e) { fail(e); } finally { setBusy(''); } };
  const login = () => run('login', async () => {
    const data = await api('POST', 'auth/login', { identifier, password, device: device() });
    if (data.verify) { await api('POST', 'auth/code', { identifier }); nav.navigate('Code', { identifier }); } else await signIn(data);
  });
  const code = () => {
    if (!identifier.trim()) { say('Indiquez votre téléphone ou votre e-mail.', true); return; }
    run('code', async () => { await api('POST', 'auth/code', { identifier }); nav.navigate('Code', { identifier, reset: true }); });
  };
  return (
    <Page>
      <Field label="Téléphone ou e-mail" value={identifier} onChangeText={setIdentifier} autoCapitalize="none" autoCorrect={false} autoComplete="username" placeholder="01 97 00 00 00" />
      <Field label="Mot de passe" value={password} onChangeText={setPassword} secureTextEntry autoComplete="current-password" onSubmitEditing={login} />
      <Btn label="Se connecter" busy={busy === 'login'} disabled={!identifier || !password} onPress={login} />
      <Btn label="Recevoir un code à la place" kind="plain" busy={busy === 'code'} onPress={code} />
      <Txt size={14} muted style={{ textAlign: 'center' }}>Le code permet aussi de choisir un nouveau mot de passe.</Txt>
    </Page>
  );
}

export function CodeScreen({ route }: any) {
  const { identifier, reset } = route.params;
  const { signIn, fail, say } = useApp();
  const [code, setCode] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const verify = async () => { setBusy(true); try { await signIn(await api('POST', 'auth/verify', { identifier, code, password: password || undefined, device: device() })); } catch (e) { fail(e); } finally { setBusy(false); } };
  return (
    <Page>
      <Txt>Si ce compte existe, un code à 6 chiffres vient d'être envoyé à {identifier}. Il est valable 10 minutes.</Txt>
      <Field label="Code" value={code} onChangeText={(t) => setCode(t.replace(/\D/g, ''))} keyboardType="number-pad" maxLength={6} autoComplete="one-time-code" textContentType="oneTimeCode" style={{ fontSize: 26, letterSpacing: 8, textAlign: 'center' }} />
      {reset && <Field label="Nouveau mot de passe (facultatif)" value={password} onChangeText={setPassword} secureTextEntry autoComplete="new-password" help="Au moins 6 caractères. Laissez vide pour garder l'ancien." />}
      <Btn label="Valider" busy={busy} disabled={code.length !== 6} onPress={verify} />
      <Btn label="Renvoyer un code" kind="plain" onPress={() => api('POST', 'auth/code', { identifier }).then(() => say('Nouveau code envoyé.')).catch(fail)} />
    </Page>
  );
}

export function RegisterScreen() {
  const nav = useNavigation<any>();
  const { church, fail } = useApp();
  const [step, setStep] = useState(1);
  const [busy, setBusy] = useState(false);
  const [consent, setConsent] = useState(false);
  const [birth, setBirth] = useState('');
  const [f, setF] = useState({ last_name: '', first_names: '', gender: '' as string, profession: '', phone: '', email: '', password: '' });
  const set = (k: keyof typeof f) => (v: string) => setF((p) => ({ ...p, [k]: v }));
  const birth_date = parseDate(birth);
  const submit = async () => {
    setBusy(true);
    const identifier = f.email.trim() || f.phone.trim();
    try {
      const { email, ...data } = f;
      await api('POST', 'auth/register', { ...data, identifier, birth_date, consent });
      nav.navigate('Code', { identifier });
    } catch (e) { fail(e); } finally { setBusy(false); }
  };
  if (step === 1) return (
    <Page>
      <Txt muted>Étape 1 sur 2 : qui êtes-vous ?</Txt>
      <Field label="Nom" value={f.last_name} onChangeText={set('last_name')} autoComplete="family-name" autoCapitalize="words" /><Field label="Prénom(s)" value={f.first_names} onChangeText={set('first_names')} autoComplete="given-name" autoCapitalize="words" />
      <DateField label="Date de naissance" value={birth} onChange={setBirth} help="Votre année de naissance n'est jamais affichée, seulement votre âge." />
      <View style={{ gap: 6 }}><Txt size={15} bold>Sexe</Txt><Chips items={[['male', 'Homme'], ['female', 'Femme']]} value={f.gender} onChange={set('gender')} /></View>
      <Field label="Profession ou activité" value={f.profession} onChangeText={set('profession')} placeholder="Élève, commerçant, enseignante…" />
      <Btn label="Continuer" disabled={!f.last_name || !f.first_names || !birth_date || !f.gender || !f.profession} onPress={() => setStep(2)} />
    </Page>
  );
  return (
    <Page>
      <Txt muted>Étape 2 sur 2 : vos accès</Txt>
      <Field label="Téléphone / WhatsApp" value={f.phone} onChangeText={set('phone')} keyboardType="phone-pad" autoComplete="tel" placeholder="01 97 00 00 00" />
      <Field label="E-mail (facultatif)" value={f.email} onChangeText={set('email')} keyboardType="email-address" autoCapitalize="none" autoComplete="email" help="Avec un e-mail, le code de vérification y est envoyé. Sinon il arrive par SMS." />
      <Field label="Mot de passe" value={f.password} onChangeText={set('password')} secureTextEntry autoComplete="new-password" help="Au moins 6 caractères" />
      <Card><Txt size={14} muted>{church.privacy}</Txt><Toggle label="J'accepte que l'église utilise ces informations" value={consent} onChange={setConsent} /></Card>
      <Btn label="Créer mon compte" busy={busy} disabled={!f.phone || f.password.length < 6 || !consent} onPress={submit} />
      <Btn label="Retour" kind="plain" onPress={() => setStep(1)} />
    </Page>
  );
}
