/**
 * The astrolabe, the system's mark (chosen on 7 December 2026): drawn on the
 * page by BrandMark, and here as one picture for the tab's icon and the icons
 * an installed app and its notices show. Its rete turns once a day, its sun
 * standing where the sun is: on the left at sunrise, at the top at noon, on
 * the right at sunset, below at midnight. Its rule shows the minutes. The
 * parts are on a 64-unit square.
 */
const rad = (degrees) => (degrees * Math.PI) / 180
const round = (n) => Math.round(n * 100) / 100
const CENTRE = { x: 32, y: 35 }
const BODY = 18.5
const SUN = { x: CENTRE.x, y: CENTRE.y - 13 }

/** A point at a distance from a centre, at a turn measured clockwise from the top. */
const at = (distance, degrees, from = CENTRE) => [
  round(from.x + distance * Math.sin(rad(degrees))),
  round(from.y - distance * Math.cos(rad(degrees))),
]
const ends = ([x1, y1], [x2, y2]) => ({ x1, y1, x2, y2 })
const rule = (half) =>
  `M${CENTRE.x} ${CENTRE.y - (BODY - 2.2)}L${CENTRE.x + half} ${CENTRE.y}L${CENTRE.x} ${CENTRE.y + BODY - 8}L${CENTRE.x - half} ${CENTRE.y}Z`

export const MARK = {
  centre: CENTRE,
  body: BODY,
  /** The ring it hangs by, the throne under it, and the throne's eye. */
  ring: { cx: 32, cy: 8.3, r: 2.3 },
  throne: 'M25.2 18.8C25.2 14.6 29 13.4 32 10.7C35 13.4 38.8 14.6 38.8 18.8Z',
  eye: { cx: 32, cy: 15.6, r: 1.15 },
  /** The day's 24 hours round the rim, every sixth longer. */
  ticks: Array.from({ length: 24 }, (_, hour) => ({
    hour,
    major: hour % 6 === 0,
    ends: ends(at(BODY - 1.7, hour * 15), at(BODY - (hour % 6 ? 3 : 4.4), hour * 15)),
  })),
  /** The rete: the sun's circle, an arc carrying three stars, and the sun with its rays. */
  ecliptic: { cx: CENTRE.x, cy: CENTRE.y - 4.4, r: 8.6 },
  arc: `M${CENTRE.x - 13.4} ${CENTRE.y + 3.6}Q${CENTRE.x} ${CENTRE.y + 11.2} ${CENTRE.x + 13.4} ${CENTRE.y + 3.6}`,
  stars: [
    [14.1, 124],
    [11.8, 180],
    [14.1, 236],
  ].map(([distance, degrees]) => {
    const [tx, ty] = at(distance, degrees)
    const [bx, by] = at(distance - 3.4, degrees)
    const [px, py] = [Math.cos(rad(degrees)) * 1.25, Math.sin(rad(degrees)) * 1.25]
    return {
      pointer: `M${round(bx + px)} ${round(by + py)}L${tx} ${ty}L${round(bx - px)} ${round(by - py)}Z`,
      cx: tx,
      cy: ty,
    }
  }),
  sun: SUN,
  rays: Array.from({ length: 8 }, (_, ray) => ends(at(3.7, ray * 45, SUN), at(4.9, ray * 45, SUN))),
  /** The rule, longer towards the minutes, with a gold mark near that end. */
  rule: rule(1.35),
  ruleBold: rule(2),
  tip: { cx: CENTRE.x, cy: CENTRE.y - (BODY - 4.8) },
}

/** Where the rete and the rule stand at a time, and the daylight: 1 by day, 0 at night, an hour's fading around six. */
export function skyAt(when) {
  const day = when.getHours() * 60 + when.getMinutes() + when.getSeconds() / 60
  return {
    rete: ((day - 720) / 1440) * 360,
    rule: (when.getMinutes() + when.getSeconds() / 60) * 6,
    light: Math.min(1, Math.max(0, Math.min(day - 360, 1080 - day) / 50 + 0.5)),
  }
}

const BRAND = { from: '#2a4f8a', to: '#152843', gold: '#dcc08d', ink: '#ffffff', deep: '#213f70' }
const attrs = (values) =>
  Object.entries(values)
    .map(([name, value]) => `${name}="${value}"`)
    .join(' ')

/**
 * The mark at a time as an SVG text. `tile: false` leaves the blue square out
 * (all white, for a notice's badge), and `bare` leaves it out but keeps the
 * mark's gold, for a navy ground of its own (a printed page's band); `full`
 * fills the square to its edges, for
 * a phone that cuts its own shape; `small` keeps the outline, the rule and the
 * sun, which a tab draws in a few pixels.
 */
export function brandIconSvg(
  when = new Date(),
  { tile = true, bare = false, full = false, small = false, scale = 1 } = {},
) {
  const { rete, rule: minutes, light } = skyAt(when)
  const coloured = tile || bare
  const gold = coloured ? BRAND.gold : BRAND.ink
  const { x, y } = CENTRE
  const turn = (degrees) => `transform="rotate(${round(degrees)} ${x} ${y})"`
  const solid = (fill) => `fill="${fill}" stroke="none"`
  const detail = !small && coloured
  const sky = small
    ? ''
    : [
        `<circle ${attrs(MARK.ecliptic)} stroke-width="1.5" opacity="0.92"/>`,
        `<path d="${MARK.arc}" stroke-width="1.3" opacity="0.85"/>`,
        ...MARK.stars.map(
          (star) =>
            `<path d="${star.pointer}" ${solid(BRAND.ink)} opacity="0.85"/><circle cx="${star.cx}" cy="${star.cy}" r="1.05" ${solid(gold)} opacity="${round(0.55 + 0.45 * (1 - light))}"/>`,
        ),
        `<g stroke="${gold}" stroke-width="0.9" opacity="${round(light)}">${MARK.rays.map((ray) => `<line ${attrs(ray)}/>`).join('')}</g>`,
      ].join('')
  const parts = [
    `<circle ${attrs(MARK.ring)} stroke-width="${small ? 2.4 : 1.6}"/>`,
    `<path d="${MARK.throne}" ${solid(BRAND.ink)}/>`,
    detail ? `<circle ${attrs(MARK.eye)} ${solid(BRAND.deep)}/>` : '',
    `<circle cx="${x}" cy="${y}" r="${BODY}" fill="${coloured ? 'rgba(255,255,255,0.08)' : 'none'}" stroke-width="${small ? 3.4 : 2.4}"/>`,
    small
      ? ''
      : `<g stroke-width="0.9">${MARK.ticks.map((tick) => `<line ${attrs(tick.ends)} opacity="${tick.major ? 0.8 : 0.38}"/>`).join('')}</g>`,
    `<g ${turn(rete)}>${sky}<circle cx="${SUN.x}" cy="${SUN.y}" r="${small ? 3.6 : 2.7}" ${solid(gold)} opacity="${round(0.42 + 0.58 * light)}"/></g>`,
    `<g ${turn(minutes)}><path d="${small ? MARK.ruleBold : MARK.rule}" ${solid(BRAND.ink)}/>${small ? '' : `<circle ${attrs(MARK.tip)} r="0.95" ${solid(gold)}/>`}</g>`,
    `<circle cx="${x}" cy="${y}" r="${small ? 2.6 : 2}" ${solid(BRAND.ink)}/>`,
    detail ? `<circle cx="${x}" cy="${y}" r="0.8" ${solid(BRAND.deep)}/>` : '',
  ].join('')
  const square =
    tile && !bare
      ? [
          '<defs>',
          `<linearGradient id="t" x1="0.2" y1="0" x2="0.8" y2="1"><stop offset="0" stop-color="${BRAND.from}"/><stop offset="1" stop-color="${BRAND.to}"/></linearGradient>`,
          '<radialGradient id="s" cx="0.25" cy="0.12" r="0.8"><stop offset="0" stop-color="#ffffff" stop-opacity="0.16"/><stop offset="0.6" stop-color="#ffffff" stop-opacity="0"/></radialGradient>',
          '</defs>',
          `<rect width="64" height="64"${full ? '' : ' rx="18"'} fill="url(#t)"/>`,
          `<rect width="64" height="64"${full ? '' : ' rx="18"'} fill="url(#s)"/>`,
        ].join('')
      : ''
  return [
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">',
    square,
    `<g fill="none" stroke="${BRAND.ink}" stroke-linecap="round" stroke-linejoin="round" transform="translate(32 32) scale(${scale}) translate(-32 -32)">${parts}</g>`,
    '</svg>',
  ].join('')
}
