import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import { createNavigationContainerRef, DarkTheme, DefaultTheme, NavigationContainer } from '@react-navigation/native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { StatusBar } from 'expo-status-bar';
import React, { useEffect, useRef } from 'react';
import { Linking, View } from 'react-native';
import { SafeAreaProvider, useSafeAreaInsets } from 'react-native-safe-area-context';
import { AppProvider, useApp } from './src/app';
import { linkFromUrl, openLink } from './src/links';
import { PlayerProvider } from './src/player';
import { listenToPush } from './src/push';
import { CodeScreen, LoginScreen, RegisterScreen, WelcomeScreen } from './src/screens/auth';
import { ChatScreen, GroupsScreen } from './src/screens/chat';
import { AnnouncementScreen, AnnouncementsScreen, HomeScreen, NotificationsScreen, VerseScreen, VersesScreen } from './src/screens/home';
import { LibraryScreen, PlaylistScreen, ReaderScreen, ResourceScreen, SongScreen } from './src/screens/library';
import { BirthdaysScreen, DirectoryScreen, MemberScreen } from './src/screens/members';
import { MiniPlayer, PlayerScreen } from './src/screens/player';
import { DevicesScreen, DisplayScreen, EditProfileScreen, PasswordScreen, PreferencesScreen, PrivacyScreen, ProfileScreen } from './src/screens/profile';
import { ProgramScreen, ProgramsScreen } from './src/screens/programs';
import { Empty, Icon, IconName, Overlays, Txt } from './src/ui';

const Stack = createNativeStackNavigator<any>();
const Tab = createBottomTabNavigator<any>();
const nav = createNavigationContainerRef<any>();

const TABS: [string, string, IconName, React.ComponentType<any>][] = [
  ['Home', 'Accueil', 'home', HomeScreen], ['Library', 'Bibliothèque', 'library', LibraryScreen], ['Programs', 'Programmes', 'calendar', ProgramsScreen], ['Groups', 'Discussions', 'chatbubbles', GroupsScreen], ['Profile', 'Profil', 'person', ProfileScreen],
];
const PAGES: [string, string, React.ComponentType<any>][] = [
  ['Announcements', 'Annonces', AnnouncementsScreen], ['Announcement', 'Annonce', AnnouncementScreen], ['Verses', 'Versets', VersesScreen], ['Verse', 'Verset du jour', VerseScreen], ['Notifications', 'Notifications', NotificationsScreen], ['Program', 'Programme', ProgramScreen],
  ['Resource', 'Message', ResourceScreen], ['Reader', 'Lecture', ReaderScreen], ['Playlist', 'Liste de lecture', PlaylistScreen], ['Song', 'Chant', SongScreen], ['Directory', 'Annuaire', DirectoryScreen], ['Member', 'Fiche du membre', MemberScreen], ['Birthdays', 'Anniversaires', BirthdaysScreen],
  ['Chat', 'Discussion', ChatScreen], ['EditProfile', 'Ma fiche', EditProfileScreen], ['Privacy', 'Confidentialité', PrivacyScreen], ['Preferences', 'Notifications', PreferencesScreen], ['Display', 'Affichage', DisplayScreen], ['Devices', 'Appareils connectés', DevicesScreen], ['Password', 'Mot de passe', PasswordScreen],
  ['Login', 'Connexion', LoginScreen], ['Register', 'Créer un compte', RegisterScreen], ['Code', 'Code de vérification', CodeScreen],
];

function Tabs() {
  const { c, online } = useApp();
  const inset = useSafeAreaInsets();
  return (
    <Tab.Navigator screenOptions={{ headerShown: false, tabBarActiveTintColor: c.accent, tabBarInactiveTintColor: c.muted, tabBarStyle: { backgroundColor: c.card, borderTopColor: c.line, height: 62 + inset.bottom, paddingTop: 4 }, tabBarLabelStyle: { fontSize: 11 }, tabBarAllowFontScaling: false }}
      screenLayout={({ children }) => <View style={{ flex: 1 }}><View style={{ flex: 1 }}>{children}</View>{!online && <View style={{ backgroundColor: c.goldSoft, padding: 8 }}><Txt size={13} color={c.gold} style={{ textAlign: 'center' }}>Hors connexion : vous voyez les dernières informations reçues.</Txt></View>}<MiniPlayer /></View>}>
      {TABS.map(([name, title, icon, component]) => <Tab.Screen key={name} name={name} component={component} options={{ title, tabBarIcon: ({ color, focused }) => <Icon name={(focused ? icon : `${icon}-outline`) as IconName} color={color as string} size={24} /> }} />)}
    </Tab.Navigator>
  );
}

function Root() {
  const { ready, c, session, prefs } = useApp();
  const pending = useRef<string | null>(null);
  const signedIn = !!session;
  const open = useRef((_: string | null) => {});
  open.current = (link) => { if (!link) return; if (nav.isReady() && signedIn) openLink(nav, link); else pending.current = link; };
  useEffect(() => {
    Linking.getInitialURL().then((u) => open.current(linkFromUrl(u ?? null)));
    const sub = Linking.addEventListener('url', (e) => open.current(linkFromUrl(e.url)));
    const push = listenToPush((l) => open.current(l));
    return () => { sub.remove(); push(); };
  }, []);
  // Un lien touché avant la connexion s'ouvre juste après.
  useEffect(() => { if (!ready || !signedIn) return; const t = setTimeout(() => { const l = pending.current; pending.current = null; open.current(l); }, 300); return () => clearTimeout(t); }, [ready, signedIn]);

  if (!ready) return <View style={{ flex: 1, backgroundColor: c.bg, justifyContent: 'center' }}><Empty text="" loading /></View>;
  const base = c.dark ? DarkTheme : DefaultTheme;
  return (
    <>
      <StatusBar style={c.dark ? 'light' : 'dark'} />
      {/* Repart de zéro à chaque connexion ou déconnexion. */}
      <NavigationContainer key={signedIn ? 'in' : prefs.guest ? 'guest' : 'out'} ref={nav} documentTitle={{ enabled: false }} theme={{ ...base, colors: { ...base.colors, primary: c.accent, background: c.bg, card: c.card, text: c.text, border: c.line } }}>
        <Stack.Navigator screenOptions={{ headerBackTitle: 'Retour', headerBackButtonDisplayMode: 'minimal', headerTintColor: c.accent, headerTitleStyle: { color: c.text } }}>
          {!signedIn && !prefs.guest ? <Stack.Screen name="Welcome" component={WelcomeScreen} options={{ headerShown: false }} /> : <Stack.Screen name="Tabs" component={Tabs} options={{ headerShown: false }} />}
          {PAGES.map(([name, title, component]) => <Stack.Screen key={name} name={name} component={component} options={{ title }} />)}
          <Stack.Screen name="Player" component={PlayerScreen} options={{ headerShown: false, presentation: 'modal' }} />
        </Stack.Navigator>
      </NavigationContainer>
      <Overlays />
    </>
  );
}

export default function App() {
  return <SafeAreaProvider><AppProvider><PlayerProvider><Root /></PlayerProvider></AppProvider></SafeAreaProvider>;
}
