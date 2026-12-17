import AsyncStorage from '@react-native-async-storage/async-storage';
import Constants, { ExecutionEnvironment } from 'expo-constants';
import * as Device from 'expo-device';
import { Platform } from 'react-native';
import { api } from './api';

// Expo Go sur Android ne gère plus les notifications : elles marchent dans l'application installée.
const supported = Platform.OS !== 'web' && !(Platform.OS === 'android' && Constants.executionEnvironment === ExecutionEnvironment.StoreClient);
const lib = (): typeof import('expo-notifications') | null => (supported ? require('expo-notifications') : null);

export async function registerPush() {
  const N = lib();
  const projectId = Constants.expoConfig?.extra?.eas?.projectId;
  if (!N || !projectId || !Device.isDevice) return;
  try {
    if (Platform.OS === 'android') await N.setNotificationChannelAsync('default', { name: 'Notifications', importance: N.AndroidImportance.HIGH });
    const permission = await N.getPermissionsAsync();
    if (!permission.granted && !(await N.requestPermissionsAsync()).granted) return;
    const { data } = await N.getExpoPushTokenAsync({ projectId });
    await AsyncStorage.setItem('push_token', data);
    await api('POST', 'me/push-token', { token: data, platform: Platform.OS });
  } catch { /* nouvel essai au prochain démarrage */ }
}

export async function forgetPushToken() {
  const token = await AsyncStorage.getItem('push_token');
  await AsyncStorage.removeItem('push_token');
  return token ?? undefined;
}

/** Ouvre la bonne page quand on touche une notification. */
export function listenToPush(open: (link: string) => void) {
  const N = lib();
  if (!N) return () => {};
  N.setNotificationHandler({ handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }) });
  const handle = (r: any) => { const link = r?.notification.request.content.data?.link; if (typeof link === 'string') open(link); };
  const last = N.getLastNotificationResponse();
  if (last) { handle(last); N.clearLastNotificationResponse(); }
  const sub = N.addNotificationResponseReceivedListener(handle);
  return () => sub.remove();
}
