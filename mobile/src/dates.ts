/** Le Bénin est toujours à UTC+1 : les heures s'affichent à l'heure de l'église, où que soit le téléphone. */
const DAYS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
export const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const pad = (n: number) => String(n).padStart(2, '0');
const local = (v: string | Date) => (typeof v === 'string' && v.length === 10 ? new Date(`${v}T12:00:00Z`) : new Date(new Date(v).getTime() + 3600000));

export const dayKey = (v: string | Date = new Date()) => local(v).toISOString().slice(0, 10);
export const addDays = (key: string, n: number) => new Date(Date.parse(`${key}T12:00:00Z`) + n * 86400000).toISOString().slice(0, 10);
export const weekday = (key: string) => (new Date(`${key}T12:00:00Z`).getUTCDay() + 6) % 7;
export const time = (v: string) => { const d = local(v); return `${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}`; };
export const longDate = (v: string) => { const d = local(v); return `${DAYS[d.getUTCDay()]} ${d.getUTCDate() === 1 ? '1er' : d.getUTCDate()} ${MONTHS[d.getUTCMonth()]}`; };
export const shortDate = (v: string) => { const d = local(v); return `${pad(d.getUTCDate())}/${pad(d.getUTCMonth() + 1)}/${d.getUTCFullYear()}`; };
export function relativeDay(v: string) {
  const key = dayKey(v);
  const today = dayKey();
  return key === today ? "Aujourd'hui" : key === addDays(today, 1) ? 'Demain' : key === addDays(today, -1) ? 'Hier' : capital(longDate(v));
}
export const ago = (v: string) => (dayKey(v) === dayKey() ? time(v) : relativeDay(v) === 'Hier' ? 'Hier' : shortDate(v));
export const capital = (s: string) => s.charAt(0).toUpperCase() + s.slice(1);
export const clock = (s: number) => { const t = Math.max(0, Math.floor(s || 0)); const h = Math.floor(t / 3600); return `${h ? `${h}:` : ''}${h ? pad(Math.floor((t % 3600) / 60)) : Math.floor(t / 60)}:${pad(t % 60)}`; };
/** « 31/12/1990 » vers « 1990-12-31 » ; null si la date n'existe pas. */
export function parseDate(text: string) {
  const m = /^(\d\d)\/(\d\d)\/(\d{4})$/.exec(text);
  if (!m) return null;
  const iso = `${m[3]}-${m[2]}-${m[1]}`;
  const d = new Date(`${iso}T12:00:00Z`);
  return !isNaN(+d) && d.toISOString().slice(0, 10) === iso && iso <= dayKey() && iso > '1900' ? iso : null;
}
