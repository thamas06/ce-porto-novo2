import { Share } from 'react-native';
import { SERVER } from './api';

const PAGES: Record<string, (id: number) => [string, object?]> = {
  announcement: (id) => ['Announcement', { id }], verse: (id) => ['Verse', { id }], program: (id) => ['Program', { id }], resource: (id) => ['Resource', { id }], song: (id) => ['Song', { id }], group: (id) => ['Chat', { id }], member: (id) => ['Member', { id }],
  birthdays: () => ['Birthdays'], resources: () => ['Tabs', { screen: 'Library' }], songs: () => ['Tabs', { screen: 'Library', params: { tab: 'songs' } }],
};
/** Ouvre « type:numéro », le format des notifications et des liens partagés. */
export function openLink(nav: { navigate: (...args: any[]) => void }, link?: string | null) {
  const [type, id] = (link ?? '').split(':');
  const page = PAGES[type]?.(Number(id));
  if (page) nav.navigate(...page);
}
export const linkFromUrl = (url: string | null) => { const m = /ouvrir\/([a-z]+)\/(\d+)/.exec(url ?? ''); return m ? `${m[1]}:${m[2]}` : null; };
export const shareText = (text: string, link?: string) => Share.share({ message: link ? `${text}\n\n${SERVER}/ouvrir/${link.replace(':', '/')}` : text }).catch(() => {});
