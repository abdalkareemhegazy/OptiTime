/**
 * A dropdown's list, put under headings.
 *
 * Every dropdown in the system that lists things belonging to something
 * bigger shows them the same way, as the department list of the prerequisite
 * map does: the browser's own list, with a heading (an `<optgroup>`) for what
 * they belong to. A department sits under its college, a teacher under their
 * department, a room under its building, a course under its department.
 *
 * Headings, and the names under each, are in alphabetical order for the
 * reading language (numbers counted as numbers, so "Hall 2" comes before
 * "Hall 10"). What belongs to nothing known goes last, under "Other"; and
 * when nothing has a heading at all, the list is one plain group with no
 * heading, which `GroupedOptions` shows as a flat list.
 */
import { collatorFor } from '@/lib/formats'

/**
 * @param {Array<any>} items
 * @param {object} how
 * @param {(item: any) => any} how.value      what the select's value becomes
 * @param {(item: any) => string} how.label   what the option reads
 * @param {(item: any) => string} [how.heading]  what it belongs to; '' for nothing known
 * @param {(item: any) => boolean} [how.disabled]
 * @param {string} [how.locale]
 * @param {string} [how.other]      the heading for what belongs to nothing known
 * @param {boolean} [how.keepOrder] keep the items' own order under each heading
 * @returns {Array<{ label: string, options: Array<{ value: any, label: string, disabled: boolean }> }>}
 */
export function groupOptions(
  items,
  { value, label, heading, disabled, locale, other = '', keepOrder = false } = {},
) {
  const byHeading = new Map()
  for (const item of Array.isArray(items) ? items : []) {
    const title = String(heading?.(item) ?? '').trim()
    if (!byHeading.has(title)) byHeading.set(title, [])
    byHeading.get(title).push({
      value: value(item),
      label: String(label(item) ?? ''),
      disabled: Boolean(disabled?.(item)),
    })
  }

  const { compare } = collatorFor(locale)
  const groups = [...byHeading.entries()]
    .filter(([title]) => title)
    .sort(([a], [b]) => compare(a, b))
    .map(([title, options]) => ({ label: title, options }))

  const loose = byHeading.get('')
  if (loose?.length) groups.push({ label: groups.length ? other : '', options: loose })

  if (!keepOrder) {
    for (const group of groups) group.options.sort((a, b) => compare(a.label, b.label))
  }
  return groups
}
