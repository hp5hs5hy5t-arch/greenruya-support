// Product logos. The server tells us which logos exist (bundled ones plus the ones Omar uploaded), so we never request a missing file.
import { h } from './ui.js';

let map = {};
export const setLogos = (m) => { if (m && typeof m === 'object') map = m; };
export const slug = (s) => String(s || '').toLowerCase().replace(/[^a-z0-9]/g, '');

/** Tries the provider, the product name, then the first word of each: "Microsoft Teams Phone" finds `microsoft`. */
export function logoUrl(vendor, name) {
  const first = (s) => slug(String(s || '').trim().split(/\s+/)[0]);
  for (const c of [slug(vendor), slug(name), first(vendor), first(name)]) if (c && map[c]) return map[c];
  return null;
}

export function logo(vendor, name, size = '') {
  const url = logoUrl(vendor, name);
  if (url) return h('img', { class: 'logo ' + size, src: url, alt: '', width: 28, height: 28, loading: 'lazy' });
  const letter = (String(vendor || name || '?').trim()[0] || '?').toUpperCase();
  return h('span', { class: 'logo mono ' + size, 'aria-hidden': 'true' }, letter);
}

/** Round picture: the person's photo when they have one, otherwise their first letter. */
export function avatar(u, size = '') {
  if (u && u.avatar) return h('img', { class: 'avatar img ' + size, src: u.avatar, alt: '', width: 34, height: 34 });
  return h('span', { class: 'avatar ' + size, 'aria-hidden': 'true' }, ((u && (u.preferred_name || u.name)) || '?').trim().charAt(0).toUpperCase());
}
export const shownName = (u) => (u && (u.preferred_name || u.name)) || '';
