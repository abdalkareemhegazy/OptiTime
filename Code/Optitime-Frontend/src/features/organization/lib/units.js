/**
 * The administrative units as a tree, as the structure's page and the account
 * editor reason about them. The API sends them flat, each with `parent_id`;
 * everything here is built from that.
 */

import { compareCodes } from '@/lib/formats'
import { codeText, localName, text } from '@/lib/names'

export const CODE_PATTERN = /^[A-Z0-9][A-Z0-9-]*$/
export const CODE_MAX = 20
export const MAX_DEPTH = 6
export const PHONE_PATTERN = /^[0-9+\-\s()]{2,30}$/
export const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/

/** QA from "Quality Assurance", numbered when something already uses it. */
export function suggestUnitCode(nameEn, units, ignoreId) {
  const words = text(nameEn)
    .toUpperCase()
    .replace(/[^A-Z0-9 ]+/g, ' ')
    .split(/\s+/)
    .filter((word) => word && !['OF', 'AND', 'THE', 'FOR', 'IN'].includes(word))
  // One word gives its start (LIB from Library); several give their initials.
  const base =
    words.length === 1
      ? words[0].slice(0, 4)
      : words
          .map((word) => word[0])
          .join('')
          .slice(0, 6)
  if (base.length < 2) return ''
  const taken = new Set(
    (units || []).filter((row) => row.id !== ignoreId).map((row) => codeText(row.code)),
  )
  let code = base
  for (let n = 2; taken.has(code); n += 1) code = `${base}${n}`
  return code
}

/** unit id → its children, in code order. */
function childrenIndex(rows) {
  const index = new Map()
  for (const row of rows) {
    const key = row.parent_id || ''
    if (!index.has(key)) index.set(key, [])
    index.get(key).push(row)
  }
  for (const list of index.values()) {
    list.sort((a, b) => compareCodes(text(a.code), text(b.code)))
  }
  return index
}

/** The ids below a unit, at any depth. */
function descendantIds(rows, id) {
  const index = childrenIndex(rows)
  const found = new Set()
  const queue = [...(index.get(id) || [])]
  while (queue.length) {
    const next = queue.shift()
    if (found.has(next.id)) continue
    found.add(next.id)
    queue.push(...(index.get(next.id) || []))
  }
  return found
}

/** How far down a unit sits (1 at the top), and how many levels it spans with what is under it. */
export function depthOf(rows, id) {
  const byId = new Map(rows.map((row) => [row.id, row]))
  let depth = 0
  const seen = new Set()
  let cursor = id
  while (cursor && !seen.has(cursor)) {
    seen.add(cursor)
    depth += 1
    cursor = byId.get(cursor)?.parent_id || ''
  }
  return depth
}

export function heightOf(rows, id) {
  const index = childrenIndex(rows)
  const walk = (unitId, seen) => {
    if (seen.has(unitId)) return 0
    seen.add(unitId)
    const children = index.get(unitId) || []
    return 1 + Math.max(0, ...children.map((child) => walk(child.id, seen)))
  }
  return walk(id, new Set())
}

/**
 * The units top to bottom, each with its depth; a unit whose parent is
 * missing stands at the top, so nothing disappears.
 */
function unitsInOrder(rows, locale) {
  const ids = new Set(rows.map((row) => row.id))
  const index = childrenIndex(rows.filter((row) => !row.parent_id || ids.has(row.parent_id)))
  const orphans = rows.filter((row) => row.parent_id && !ids.has(row.parent_id))
  const nodes = []
  const seen = new Set()
  const walk = (row, depth) => {
    if (seen.has(row.id)) return
    seen.add(row.id)
    nodes.push({
      id: row.id,
      depth,
      code: text(row.code),
      name: localName(row, locale),
      isActive: row.is_active !== false,
    })
    ;(index.get(row.id) || []).forEach((child) => walk(child, depth + 1))
  }
  ;[...(index.get('') || []), ...orphans].forEach((row) => walk(row, 1))
  return nodes
}

/**
 * Units to choose a parent from, indented by depth: every unit but the one
 * being placed and those below it.
 */
export function parentOptions(rows, locale, excludeId) {
  const excluded = excludeId ? descendantIds(rows, excludeId) : new Set()
  if (excludeId) excluded.add(excludeId)
  return unitsInOrder(rows, locale)
    .filter((node) => !excluded.has(node.id))
    .map((node) => ({
      id: node.id,
      depth: node.depth,
      // No-break spaces: a select collapses ordinary ones at the start of an option.
      label: `${'\u00A0\u00A0\u00A0'.repeat(node.depth - 1)}${node.depth > 1 ? '└ ' : ''}${node.code} · ${node.name}`,
      isActive: node.isActive,
    }))
}
