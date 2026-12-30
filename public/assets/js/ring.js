// The Green Ruya ring: outer ring plus two half rings. Same geometry as greenruya.com.
export const RING = {"OUTER": "M0 260a260 260 0 1 0 520 0a260 260 0 1 0 -520 0ZM118.5 260a141.5 141.5 0 1 0 283.0 0a141.5 141.5 0 1 0 -283.0 0Z", "TOP": "M118.5 260A141.5 141.5 0 0 1 401.5 260H329A69 69 0 0 0 191 260Z", "BOT": "M118.5 260A141.5 141.5 0 0 0 401.5 260H329A69 69 0 0 1 191 260Z"};
const NS = 'http://www.w3.org/2000/svg';

/** Builds the animated ring. Used as the loading indicator across the portal. */
export function ringLoader(cls = '') {
  const svg = document.createElementNS(NS, 'svg');
  svg.setAttribute('viewBox', '0 0 520 520');
  svg.setAttribute('class', 'ring-loader ' + cls);
  svg.setAttribute('aria-hidden', 'true');
  svg.setAttribute('focusable', 'false');
  const mk = (cls, d, evenodd) => {
    const p = document.createElementNS(NS, 'path');
    p.setAttribute('d', d);
    p.setAttribute('class', cls);
    if (evenodd) p.setAttribute('fill-rule', 'evenodd');
    return p;
  };
  svg.append(mk('rl-o', RING.OUTER, true));
  const g = document.createElementNS(NS, 'g');
  g.setAttribute('class', 'rl-in');
  g.append(mk('rl-t', RING.TOP), mk('rl-b', RING.BOT));
  svg.append(g);
  return svg;
}
