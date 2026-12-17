import Ionicons from '@expo/vector-icons/Ionicons';
import React, { useEffect, useState } from 'react';
import { ActivityIndicator, FlatList, Image, KeyboardAvoidingView, Modal, Platform, Pressable, RefreshControl, ScrollView, StyleProp, Switch, Text, TextInput, TextInputProps, TextProps, TextStyle, View, ViewStyle } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { media } from './api';
import { useApp } from './app';

export type IconName = React.ComponentProps<typeof Ionicons>['name'];

export function Txt({ size = 16, color, bold, muted, style, ...props }: TextProps & { size?: number; color?: string; bold?: boolean; muted?: boolean }) {
  const { c, prefs } = useApp();
  return <Text maxFontSizeMultiplier={1.4} {...props} style={[{ fontSize: size * prefs.size, lineHeight: size * prefs.size * 1.4, color: color ?? (muted ? c.muted : c.text), fontWeight: bold ? '700' : '400' }, style]} />;
}
export function Icon({ name, size = 22, color }: { name: IconName; size?: number; color?: string }) {
  const { c } = useApp();
  return <Ionicons aria-hidden importantForAccessibility="no" name={name} size={size} color={color ?? c.muted} />;
}

export function Btn({ label, onPress, icon, kind = 'primary', busy, disabled, small, style }: { label: string; onPress: () => void; icon?: IconName; kind?: 'primary' | 'plain' | 'danger'; busy?: boolean; disabled?: boolean; small?: boolean; style?: StyleProp<ViewStyle> }) {
  const { c } = useApp();
  const color = kind === 'primary' ? c.onBrand : kind === 'danger' ? c.danger : c.accent;
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={label} accessibilityState={{ disabled: disabled || busy, busy }} disabled={disabled || busy} onPress={onPress}
      style={({ pressed }) => [{ minHeight: small ? 40 : 52, paddingHorizontal: small ? 14 : 20, paddingVertical: 8, borderRadius: 14, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, backgroundColor: kind === 'primary' ? c.brand : c.card, borderWidth: kind === 'primary' ? 0 : 1, borderColor: c.line, opacity: disabled || busy ? 0.55 : pressed ? 0.8 : 1 }, style]}>
      {busy ? <ActivityIndicator color={color} /> : icon && <Icon name={icon} size={small ? 18 : 20} color={color} />}
      <Txt size={small ? 14 : 16} bold color={color} style={{ textAlign: 'center', flexShrink: 1 }}>{label}</Txt>
    </Pressable>
  );
}
export function IconBtn({ icon, label, onPress, color, size = 24, disabled }: { icon: IconName; label: string; onPress: () => void; color?: string; size?: number; disabled?: boolean }) {
  return <Pressable accessibilityRole="button" accessibilityLabel={label} disabled={disabled} onPress={onPress} hitSlop={4} style={({ pressed }) => ({ minWidth: 44, minHeight: 44, alignItems: 'center', justifyContent: 'center', opacity: disabled ? 0.3 : pressed ? 0.5 : 1 })}><Icon name={icon} size={size} color={color} /></Pressable>;
}
export function Card({ children, onPress, style, label }: { children: React.ReactNode; onPress?: () => void; style?: StyleProp<ViewStyle>; label?: string }) {
  const { c } = useApp();
  const base: ViewStyle = { backgroundColor: c.card, borderRadius: 16, padding: 16, borderWidth: 1, borderColor: c.line };
  return onPress ? <Pressable accessibilityRole="button" accessibilityLabel={label} onPress={onPress} style={({ pressed }) => [base, style, pressed && { opacity: 0.8 }]}>{children}</Pressable> : <View style={[base, style]}>{children}</View>;
}
export function Badge({ text, tone = 'soft', center }: { text: string; tone?: 'soft' | 'gold' | 'danger'; center?: boolean }) {
  const { c } = useApp();
  return <View style={{ alignSelf: center ? 'center' : 'flex-start', borderRadius: 99, paddingHorizontal: 10, paddingVertical: 2, backgroundColor: tone === 'gold' ? c.goldSoft : tone === 'danger' ? c.danger : c.soft }}><Txt size={12} bold color={tone === 'gold' ? c.gold : tone === 'danger' ? (c.dark ? '#111' : '#fff') : c.accent}>{text}</Txt></View>;
}
export function Avatar({ uri, name = '', size = 44 }: { uri?: string | null; name?: string; size?: number }) {
  const { c } = useApp();
  if (uri) return <Image source={{ uri: media(uri) }} style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: c.line }} />;
  return <View style={{ width: size, height: size, borderRadius: size / 2, backgroundColor: c.soft, alignItems: 'center', justifyContent: 'center' }}><Text allowFontScaling={false} style={{ color: c.accent, fontWeight: '700', fontSize: size * 0.36 }}>{name.split(' ').filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase()}</Text></View>;
}
export function Field({ label, help, error, style, ...props }: TextInputProps & { label?: string; help?: string; error?: string }) {
  const { c, prefs } = useApp();
  const [hidden, setHidden] = useState(!!props.secureTextEntry);
  return (
    <View style={{ gap: 6 }}>
      {label && <Txt size={15} bold>{label}</Txt>}
      <View style={{ flexDirection: 'row', alignItems: props.multiline ? 'flex-start' : 'center', borderWidth: 1, borderColor: error ? c.danger : c.line, borderRadius: 12, backgroundColor: c.field }}>
        <TextInput accessibilityLabel={label ?? props.placeholder} placeholderTextColor={c.muted} maxFontSizeMultiplier={1.4} {...props} secureTextEntry={hidden} style={[{ flex: 1, minHeight: 50, paddingHorizontal: 14, paddingVertical: 12, fontSize: 16 * prefs.size, color: c.text, textAlignVertical: props.multiline ? 'top' : 'center', minWidth: 0 }, style]} />
        {props.secureTextEntry && <IconBtn icon={hidden ? 'eye-outline' : 'eye-off-outline'} label={hidden ? 'Afficher le mot de passe' : 'Masquer le mot de passe'} onPress={() => setHidden(!hidden)} />}
      </View>
      {(error || help) && <Txt size={13} color={error ? c.danger : c.muted}>{error ?? help}</Txt>}
    </View>
  );
}
/** Saisie d'une date au clavier : 31/12/1990. */
export const DateField = ({ value, onChange, ...props }: { label: string; value: string; onChange: (v: string) => void; help?: string }) => (
  <Field {...props} value={value} keyboardType="number-pad" placeholder="JJ/MM/AAAA" maxLength={10} onChangeText={(t) => {
    if (t.length < value.length) { onChange(t); return; }
    const d = t.replace(/\D/g, '').slice(0, 8);
    onChange(d.length >= 4 ? `${d.slice(0, 2)}/${d.slice(2, 4)}/${d.slice(4)}` : d.length >= 2 ? `${d.slice(0, 2)}/${d.slice(2)}` : d);
  }} />
);
export function Search({ value, onChange, placeholder }: { value: string; onChange: (v: string) => void; placeholder: string }) {
  const [text, setText] = useState(value);
  useEffect(() => { const t = setTimeout(() => onChange(text.trim()), 300); return () => clearTimeout(t); }, [text]); // eslint-disable-line react-hooks/exhaustive-deps
  return <Field value={text} onChangeText={setText} placeholder={placeholder} returnKeyType="search" autoCorrect={false} clearButtonMode="while-editing" />;
}
export function Chips<T extends string | number>({ items, value, onChange }: { items: [T, string][]; value: T; onChange: (v: T) => void }) {
  const { c } = useApp();
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ flexGrow: 0 }} contentContainerStyle={{ gap: 8 }} keyboardShouldPersistTaps="handled">
      {items.map(([key, label]) => <Pressable key={key} accessibilityRole="button" accessibilityState={{ selected: key === value }} onPress={() => onChange(key)} style={{ minHeight: 40, justifyContent: 'center', paddingHorizontal: 16, borderRadius: 99, borderWidth: 1, borderColor: key === value ? c.brand : c.line, backgroundColor: key === value ? c.brand : c.card }}><Txt size={14} bold={key === value} color={key === value ? c.onBrand : c.text}>{label}</Txt></Pressable>)}
    </ScrollView>
  );
}
export function Segments<T extends string>({ items, value, onChange }: { items: [T, string][]; value: T; onChange: (v: T) => void }) {
  const { c } = useApp();
  return <View style={{ flexDirection: 'row', backgroundColor: c.line, borderRadius: 12, padding: 3 }}>{items.map(([key, label]) => <Pressable key={key} accessibilityRole="tab" accessibilityState={{ selected: key === value }} onPress={() => onChange(key)} style={{ flex: 1, minHeight: 42, alignItems: 'center', justifyContent: 'center', borderRadius: 10, backgroundColor: key === value ? c.card : 'transparent' }}><Txt size={15} bold={key === value} color={key === value ? c.accent : c.muted}>{label}</Txt></Pressable>)}</View>;
}
export function Toggle({ label, help, value, onChange }: { label: string; help?: string; value: boolean; onChange: (v: boolean) => void }) {
  const { c } = useApp();
  return <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 52 }}><View style={{ flex: 1 }}><Txt>{label}</Txt>{help && <Txt size={13} muted>{help}</Txt>}</View><Switch accessibilityLabel={label} value={value} onValueChange={onChange} trackColor={{ true: c.brand, false: c.line }} /></View>;
}
export function Line({ icon, title, subtitle, onPress, right, danger, left }: { icon?: IconName; left?: React.ReactNode; title: string; subtitle?: string | null; onPress?: () => void; right?: React.ReactNode; danger?: boolean }) {
  const { c } = useApp();
  return (
    <Pressable accessibilityRole={onPress ? 'button' : undefined} accessibilityLabel={title} disabled={!onPress} onPress={onPress} style={({ pressed }) => ({ flexDirection: 'row', alignItems: 'center', gap: 14, minHeight: 60, paddingVertical: 8, opacity: pressed ? 0.6 : 1 })}>
      {left ?? (icon && <Icon name={icon} color={danger ? c.danger : c.accent} />)}
      <View style={{ flex: 1 }}><Txt bold={!!subtitle} color={danger ? c.danger : undefined} numberOfLines={2}>{title}</Txt>{!!subtitle && <Txt size={14} muted numberOfLines={2}>{subtitle}</Txt>}</View>
      {right ?? (onPress && <Icon name="chevron-forward" size={18} />)}
    </Pressable>
  );
}
export const Title = ({ children, action }: { children: string; action?: React.ReactNode }) => <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', minHeight: 40 }}><Txt size={19} bold accessibilityRole="header">{children}</Txt>{action}</View>;

export function Empty({ text, icon = 'file-tray-outline', loading, error, retry }: { text: string; icon?: IconName; loading?: boolean; error?: string | null; retry?: () => void }) {
  const { c } = useApp();
  if (loading) return <ActivityIndicator style={{ margin: 40 }} color={c.accent} accessibilityLabel="Chargement" />;
  return <View style={{ alignItems: 'center', padding: 32, gap: 12 }}><Icon name={error ? 'cloud-offline-outline' : icon} size={40} /><Txt muted style={{ textAlign: 'center' }}>{error ?? text}</Txt>{error && retry && <Btn small kind="plain" label="Réessayer" onPress={retry} />}</View>;
}

const GAP = { padding: 16, gap: 16, width: '100%', maxWidth: 720, alignSelf: 'center' } as const;
/** Page défilante, avec le clavier et le rafraîchissement. */
export function Page({ children, refreshing = false, onRefresh, top }: { children: React.ReactNode; refreshing?: boolean; onRefresh?: () => void; top?: boolean }) {
  const { c } = useApp();
  const inset = useSafeAreaInsets();
  return (
    <KeyboardAvoidingView style={{ flex: 1, backgroundColor: c.bg }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={top ? 0 : 90}>
      <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={[GAP, { paddingTop: top ? inset.top + 12 : 16, paddingBottom: 32 + (top ? 0 : inset.bottom) }]} refreshControl={onRefresh && <RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={c.accent} />}>{children}</ScrollView>
    </KeyboardAvoidingView>
  );
}
export function List({ list, render, header, empty, icon, top }: { list: { rows: any[]; loading: boolean; error: string | null; reload: () => void; next?: () => void }; render: (item: any, index: number) => React.ReactElement; header?: React.ReactElement; empty: string; icon?: IconName; top?: boolean }) {
  const { c } = useApp();
  const inset = useSafeAreaInsets();
  return (
    <FlatList style={{ flex: 1, backgroundColor: c.bg }} contentContainerStyle={[GAP, { gap: 12, paddingTop: top ? inset.top + 12 : 16, paddingBottom: 32 }]} data={list.rows} keyExtractor={(i) => String(i.key ?? i.id)} renderItem={({ item, index }) => render(item, index)}
      ListHeaderComponent={header} keyboardShouldPersistTaps="handled" onEndReached={list.next} onEndReachedThreshold={0.5} refreshControl={<RefreshControl refreshing={list.loading && list.rows.length > 0} onRefresh={list.reload} tintColor={c.accent} />}
      ListEmptyComponent={<Empty text={empty} icon={icon} loading={list.loading} error={list.error} retry={list.reload} />} />
  );
}
/** Aussi affiché dans les fenêtres, qui passent au-dessus de la page. */
function Toast() {
  const { toast } = useApp();
  const inset = useSafeAreaInsets();
  if (!toast) return null;
  return <View pointerEvents="none" accessibilityLiveRegion="polite" style={{ position: 'absolute', left: 16, right: 16, top: inset.top + 12, alignItems: 'center' }}><View style={{ backgroundColor: toast.error ? '#991b1b' : '#14532d', borderRadius: 14, paddingHorizontal: 18, paddingVertical: 12, maxWidth: 480 }}><Txt size={15} color="#fff">{toast.text}</Txt></View></View>;
}
export function Sheet({ title, onClose, children }: { title: string; onClose: () => void; children: React.ReactNode }) {
  const { c } = useApp();
  const inset = useSafeAreaInsets();
  return (
    <Modal transparent animationType="slide" onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1, justifyContent: 'flex-end' }}>
        <Pressable accessibilityLabel="Fermer" style={{ position: 'absolute', inset: 0, backgroundColor: '#0009' }} onPress={onClose} />
        <View style={{ backgroundColor: c.bg, borderTopLeftRadius: 24, borderTopRightRadius: 24, maxHeight: '88%', width: '100%', maxWidth: 720, alignSelf: 'center' }}>
          <View style={{ flexDirection: 'row', alignItems: 'center', paddingLeft: 20, paddingRight: 8, paddingTop: 10 }}><Txt size={18} bold style={{ flex: 1 }}>{title}</Txt><IconBtn icon="close" label="Fermer" onPress={onClose} /></View>
          <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 20, gap: 14, paddingBottom: 20 + inset.bottom }}>{children}</ScrollView>
        </View>
      </KeyboardAvoidingView>
      <Toast />
    </Modal>
  );
}
/** Messages courts et confirmations. */
export function Overlays() {
  const { c, dialog, ask } = useApp();
  return (
    <>
      {dialog && (
        <Modal transparent animationType="fade" onRequestClose={() => ask(null)}>
          <View style={{ flex: 1, backgroundColor: '#0009', justifyContent: 'center', padding: 24 }}>
            <View accessibilityViewIsModal style={{ backgroundColor: c.card, borderRadius: 20, padding: 20, gap: 10, width: '100%', maxWidth: 420, alignSelf: 'center' }}>
              <Txt size={18} bold>{dialog.title}</Txt>{dialog.message && <Txt muted>{dialog.message}</Txt>}
              {dialog.choices.map((x) => <Btn key={x.label} label={x.label} kind={x.danger ? 'danger' : 'plain'} onPress={() => { ask(null); x.onPress?.(); }} />)}
              <Btn label="Annuler" kind="plain" style={{ borderWidth: 0 }} onPress={() => ask(null)} />
            </View>
          </View>
        </Modal>
      )}
      <Toast />
    </>
  );
}
export function Rich({ text, size = 16 }: { text: string; size?: number }) { return <Txt size={size} selectable style={{ lineHeight: undefined }}>{text}</Txt>; }
