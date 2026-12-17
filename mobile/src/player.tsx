import AsyncStorage from '@react-native-async-storage/async-storage';
import { type AudioPlayer, createAudioPlayer, setAudioModeAsync } from 'expo-audio';
import React, { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { api, media } from './api';
import { useApp } from './app';
import { localFile } from './downloads';

export type Track = { key: string; type: 'song' | 'resource' | 'voice'; id: number; title: string; subtitle?: string; url: string; cover?: string | null; lyrics?: string | null };
type Repeat = 'none' | 'all' | 'one';
type Player = {
  track: Track | null; playing: boolean; loading: boolean; rate: number; shuffle: boolean; repeat: Repeat; hasNext: boolean;
  play: (tracks: Track[], index?: number) => void; toggle: () => void; pause: () => void; next: () => void; previous: () => void; seek: (s: number) => void; setRate: (r: number) => void; toggleShuffle: () => void; cycleRepeat: () => void; stop: () => void;
};
const Ctx = createContext<Player>(null as any);
const Progress = createContext({ position: 0, duration: 0 });

export const songTrack = (s: any): Track => ({ key: `song:${s.id}`, type: 'song', id: s.id, title: s.title, subtitle: s.artist ?? undefined, url: s.file, cover: s.cover, lyrics: s.lyrics });
export const resourceTrack = (r: any): Track => ({ key: `resource:${r.id}`, type: 'resource', id: r.id, title: r.title, subtitle: r.author ?? undefined, url: r.file, cover: r.cover });

const expired = (url: string) => { const m = /[?&]expires=(\d+)/.exec(url); return !!m && Number(m[1]) * 1000 < Date.now() + 60000; };
const shuffled = (n: number, first: number) => { const rest = Array.from({ length: n }, (_, i) => i).filter((i) => i !== first); for (let i = rest.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [rest[i], rest[j]] = [rest[j], rest[i]]; } return [first, ...rest]; };

export function PlayerProvider({ children }: { children: React.ReactNode }) {
  const { say, session } = useApp();
  const audio = useRef<AudioPlayer>(null);
  const queue = useRef<{ tracks: Track[]; order: number[]; at: number }>({ tracks: [], order: [], at: 0 });
  const job = useRef({ id: 0, resume: 0, finished: false, saved: 0, retried: false });
  const [track, setTrack] = useState<Track | null>(null);
  const [playing, setPlaying] = useState(false);
  const [loading, setLoading] = useState(false);
  const [progress, setProgress] = useState({ position: 0, duration: 0 });
  const [rate, setRateState] = useState(1);
  const [shuffle, setShuffle] = useState(false);
  const [repeat, setRepeat] = useState<Repeat>('none');
  const live = useRef({ track, rate, shuffle, repeat });
  live.current = { track, rate, shuffle, repeat };

  const start = useCallback(async (t: Track, fresh = false) => {
    const id = ++job.current.id;
    Object.assign(job.current, { finished: false, resume: 0, saved: 0, retried: fresh });
    live.current.track = t;
    setTrack(t);
    setLoading(true);
    setProgress({ position: 0, duration: 0 });
    let uri = localFile(t.key)?.uri;
    if (!uri) {
      let url = t.url;
      if ((fresh || expired(url)) && t.type !== 'voice') url = (await api('GET', `${t.type}s/${t.id}`).catch(() => null))?.file ?? url;
      uri = media(url);
    }
    const resume = t.type === 'resource' ? Number(await AsyncStorage.getItem(`position:${t.key}`)) || 0 : 0;
    if (id !== job.current.id || !uri) return;
    if (!audio.current) {
      await setAudioModeAsync({ playsInSilentMode: true, shouldPlayInBackground: true, interruptionMode: 'doNotMix' }).catch(() => {});
      audio.current = createAudioPlayer(null, { updateInterval: 500 });
      audio.current.addListener('playbackStatusUpdate', (s) => onStatus.current(s));
    }
    job.current.resume = resume;
    audio.current.replace({ uri });
    audio.current.play();
    try { audio.current.setActiveForLockScreen(true, { title: t.title, artist: t.subtitle, artworkUrl: media(t.cover) }); } catch { /* non géré ici */ }
    if (t.type !== 'voice') api('POST', `plays/${t.type}/${t.id}`).catch(() => {});
  }, []);

  const move = useCallback((step: number, auto = false) => {
    const q = queue.current;
    if (!q.tracks.length) return;
    let at = q.at + step;
    if (at >= q.order.length || at < 0) {
      if (auto && live.current.repeat !== 'all') { setPlaying(false); return; }
      at = (at + q.order.length) % q.order.length;
    }
    q.at = at;
    start(q.tracks[q.order[at]]);
  }, [start]);

  const onStatus = useRef<(s: any) => void>(() => {});
  onStatus.current = (s) => {
    const t = live.current.track;
    if (!t) return;
    setPlaying(s.playing);
    setLoading(!s.isLoaded || (s.isBuffering && s.playing && !s.currentTime));
    setProgress({ position: s.currentTime || 0, duration: Number.isFinite(s.duration) ? s.duration : 0 });
    if (s.error) {
      // Adresse périmée ou coupure : un seul nouvel essai.
      if (!job.current.retried) start(t, true);
      else { setLoading(false); say('Lecture impossible. Vérifiez votre connexion.', true); }
      return;
    }
    if (s.isLoaded && job.current.resume) {
      const to = job.current.resume;
      job.current.resume = 0;
      if (!s.duration || to < s.duration - 15) audio.current?.seekTo(to);
    }
    if (s.isLoaded && audio.current && audio.current.playbackRate !== live.current.rate && t.type === 'resource') audio.current.setPlaybackRate(live.current.rate);
    if (t.type === 'resource' && s.playing && Math.abs(s.currentTime - job.current.saved) >= 5) {
      job.current.saved = s.currentTime;
      AsyncStorage.setItem(`position:${t.key}`, String(Math.floor(s.currentTime)));
    }
    if (s.didJustFinish && !job.current.finished) {
      job.current.finished = true;
      if (t.type === 'resource') AsyncStorage.removeItem(`position:${t.key}`);
      if (live.current.repeat === 'one' && t.type === 'song') start(t);
      else move(1, true);
    }
  };

  const play = useCallback((tracks: Track[], index = 0) => {
    queue.current = { tracks, order: live.current.shuffle ? shuffled(tracks.length, index) : tracks.map((_, i) => i), at: live.current.shuffle ? 0 : index };
    start(tracks[index]);
  }, [start]);
  const pause = useCallback(() => audio.current?.pause(), []);
  const seek = useCallback((s: number) => { audio.current?.seekTo(Math.max(0, s)); setProgress((p) => ({ ...p, position: Math.max(0, s) })); job.current.finished = false; }, []);
  const stop = useCallback(() => {
    job.current.id++;
    audio.current?.pause();
    try { audio.current?.clearLockScreenControls(); } catch { /* non géré ici */ }
    live.current.track = null;
    setTrack(null);
    setPlaying(false);
  }, []);
  const toggle = useCallback(() => {
    const a = audio.current;
    if (!a) return;
    if (a.playing) a.pause();
    else if (job.current.finished && live.current.track) start(live.current.track);
    else a.play();
  }, [start]);
  const toggleShuffle = useCallback(() => setShuffle((on) => {
    const q = queue.current;
    const now = q.order[q.at] ?? 0;
    q.order = on ? q.tracks.map((_, i) => i) : shuffled(q.tracks.length, now);
    q.at = on ? now : 0;
    return !on;
  }), []);
  const signedIn = !!session;
  useEffect(() => { if (!signedIn) stop(); }, [signedIn, stop]);

  const value = useMemo<Player>(() => ({
    track, playing, loading, rate, shuffle, repeat, hasNext: queue.current.tracks.length > 1, play, toggle, pause, seek, stop, toggleShuffle,
    next: () => move(1), previous: () => ((audio.current?.currentTime ?? 0) > 5 || queue.current.tracks.length < 2 ? seek(0) : move(-1)),
    setRate: (r) => { setRateState(r); audio.current?.setPlaybackRate(r); }, cycleRepeat: () => setRepeat((r) => (r === 'none' ? 'all' : r === 'all' ? 'one' : 'none')),
  }), [track, playing, loading, rate, shuffle, repeat, play, toggle, pause, seek, stop, toggleShuffle, move]);
  return <Ctx.Provider value={value}><Progress.Provider value={progress}>{children}</Progress.Provider></Ctx.Provider>;
}
export const usePlayer = () => useContext(Ctx);
export const useProgress = () => useContext(Progress);
