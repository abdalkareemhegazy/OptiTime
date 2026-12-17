/**
 * A small .xlsx writer: enough of Office Open XML for tables people open in
 * Excel, LibreOffice or Google Sheets without a warning — named sheets, a
 * bold header row frozen at the top, column widths, numbers kept numbers,
 * and right-to-left sheets for Arabic — and for sheets laid out cell by cell:
 * cells coloured, bordered and aligned, runs of text in their own fonts,
 * merged cells, rows of their own height, and pages set up for printing.
 *
 * The workbook is a zip of a few XML parts, each compressed by the browser's
 * own deflate where it has one (and stored as it is where it has not, which
 * every reader accepts too), so nothing has to be installed.
 */

import { PAPER } from '@/lib/paper'

const encoder = new TextEncoder()

/* ---- CRC-32, as zip needs it ------------------------------------------------------- */

const CRC_TABLE = (() => {
  const table = new Uint32Array(256)
  for (let n = 0; n < 256; n += 1) {
    let c = n
    for (let k = 0; k < 8; k += 1) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1
    table[n] = c >>> 0
  }
  return table
})()

function crc32(bytes) {
  let crc = 0xffffffff
  for (let i = 0; i < bytes.length; i += 1) crc = CRC_TABLE[(crc ^ bytes[i]) & 0xff] ^ (crc >>> 8)
  return (crc ^ 0xffffffff) >>> 0
}

/* ---- A zip ------------------------------------------------------------------------- */

/**
 * A part compressed with the browser's own deflate, or null where the browser
 * has none: a sheet's XML is mostly the same few tags over and over, and comes
 * out at a tenth of its size.
 */
async function deflated(bytes) {
  if (typeof CompressionStream === 'undefined') return null
  try {
    const stream = new Blob([bytes]).stream().pipeThrough(new CompressionStream('deflate-raw'))
    return new Uint8Array(await new Response(stream).arrayBuffer())
  } catch {
    return null
  }
}

/**
 * @param {Array<{ name: string, data: string }>} files
 * @returns {Promise<Uint8Array>}
 */
async function zip(files) {
  const parts = []
  const central = []
  let offset = 0
  // 1 January 2026, 00:00 — a fixed stamp, so the same table makes the same file.
  const dosTime = 0
  const dosDate = ((2026 - 1980) << 9) | (1 << 5) | 1

  for (const file of files) {
    const name = encoder.encode(file.name)
    const data = encoder.encode(file.data)
    const crc = crc32(data)
    const packed = await deflated(data)
    const smaller = packed && packed.length < data.length
    const body = smaller ? packed : data
    // 8: deflated; 0: stored as it is.
    const method = smaller ? 8 : 0

    const local = new DataView(new ArrayBuffer(30))
    local.setUint32(0, 0x04034b50, true)
    local.setUint16(4, 20, true)
    local.setUint16(6, 0x0800, true) // names are UTF-8
    local.setUint16(8, method, true)
    local.setUint16(10, dosTime, true)
    local.setUint16(12, dosDate, true)
    local.setUint32(14, crc, true)
    local.setUint32(18, body.length, true)
    local.setUint32(22, data.length, true)
    local.setUint16(26, name.length, true)
    local.setUint16(28, 0, true)
    parts.push(new Uint8Array(local.buffer), name, body)

    const entry = new DataView(new ArrayBuffer(46))
    entry.setUint32(0, 0x02014b50, true)
    entry.setUint16(4, 20, true)
    entry.setUint16(6, 20, true)
    entry.setUint16(8, 0x0800, true)
    entry.setUint16(10, method, true)
    entry.setUint16(12, dosTime, true)
    entry.setUint16(14, dosDate, true)
    entry.setUint32(16, crc, true)
    entry.setUint32(20, body.length, true)
    entry.setUint32(24, data.length, true)
    entry.setUint16(28, name.length, true)
    entry.setUint32(42, offset, true)
    central.push(new Uint8Array(entry.buffer), name)

    offset += 30 + name.length + body.length
  }

  const centralSize = central.reduce((sum, part) => sum + part.length, 0)
  const end = new DataView(new ArrayBuffer(22))
  end.setUint32(0, 0x06054b50, true)
  end.setUint16(8, files.length, true)
  end.setUint16(10, files.length, true)
  end.setUint32(12, centralSize, true)
  end.setUint32(16, offset, true)

  const all = [...parts, ...central, new Uint8Array(end.buffer)]
  const out = new Uint8Array(all.reduce((sum, part) => sum + part.length, 0))
  let at = 0
  for (const part of all) {
    out.set(part, at)
    at += part.length
  }
  return out
}

/* ---- The workbook ------------------------------------------------------------------ */

function escapeXml(value) {
  return (
    `${value ?? ''}`
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      // Characters XML 1.0 cannot hold at all: the control characters but tab and line breaks.
      .replace(/[^\t\n\r -\u{10ffff}]/gu, '')
  )
}

function columnName(index) {
  let name = ''
  let n = index + 1
  while (n > 0) {
    const rest = (n - 1) % 26
    name = String.fromCharCode(65 + rest) + name
    n = Math.floor((n - 1) / 26)
  }
  return name
}

/** A cell's reference from its row and column, both from 0: (2, 1) is "B3". */
function cellRef(row, column) {
  return `${columnName(column)}${row + 1}`
}

/* ---- Styles -------------------------------------------------------------------------- */

/**
 * The look of a cell, as a sheet of cells gives it:
 *
 * - `font`: { b, i, sz, color: 'RRGGBB', name }
 * - `fill`: 'RRGGBB'
 * - `border`: { color: 'RRGGBB', style: 'thin' | 'medium' | 'hair' | 'dashed',
 *   sides: ['left', 'right', 'top', 'bottom'] (all four when left out) }
 * - `align`: { h: 'left' | 'center' | 'right', v: 'top' | 'center' | 'bottom',
 *   wrap, rtl }
 *
 * @typedef {{ font?: object, fill?: string, border?: object, align?: object }} CellStyle
 */

const FONT_NAME = 'Arial'

function fontXml({ b, i, sz = 10, color = PAPER.text, name = FONT_NAME } = {}) {
  return (
    '<font>' +
    (b ? '<b/>' : '') +
    (i ? '<i/>' : '') +
    `<sz val="${sz}"/><color rgb="FF${color}"/><name val="${escapeXml(name)}"/></font>`
  )
}

function fillXml(rgb) {
  return rgb
    ? `<fill><patternFill patternType="solid"><fgColor rgb="FF${rgb}"/><bgColor indexed="64"/></patternFill></fill>`
    : '<fill><patternFill patternType="none"/></fill>'
}

function borderXml(border) {
  if (!border) return '<border><left/><right/><top/><bottom/><diagonal/></border>'
  const sides = border.sides ?? ['left', 'right', 'top', 'bottom']
  const side = (name) =>
    sides.includes(name)
      ? `<${name} style="${border.style ?? 'thin'}"><color rgb="FF${border.color ?? PAPER.line}"/></${name}>`
      : `<${name}/>`
  return `<border>${side('left')}${side('right')}${side('top')}${side('bottom')}<diagonal/></border>`
}

function alignmentXml(align) {
  if (!align) return ''
  const parts = []
  if (align.h) parts.push(`horizontal="${align.h}"`)
  if (align.v) parts.push(`vertical="${align.v}"`)
  if (align.wrap) parts.push('wrapText="1"')
  if (align.rtl !== undefined) parts.push(`readingOrder="${align.rtl ? 2 : 1}"`)
  return parts.length ? `<alignment ${parts.join(' ')}/>` : ''
}

/**
 * The workbook's styles: the three every table sheet uses (plain, its
 * header, its wrapped body), and each look a sheet of cells asks for, made
 * once however many cells share it.
 */
class StyleBook {
  constructor() {
    this.fonts = [
      fontXml({ sz: 11, name: 'Calibri', color: '000000' }),
      fontXml({ b: true, sz: 11, name: 'Calibri', color: PAPER.head }),
    ]
    this.fills = [
      fillXml(''),
      '<fill><patternFill patternType="gray125"/></fill>',
      fillXml(PAPER.brandWash),
    ]
    this.borders = [
      borderXml(null),
      `<border><left/><right/><top/><bottom style="thin"><color rgb="FF${PAPER.line}"/></bottom><diagonal/></border>`,
    ]
    this.xfs = [
      '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>',
      '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>',
      '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>',
    ]
    this.known = new Map()
    this.parts = { fonts: new Map(), fills: new Map(), borders: new Map() }
  }

  part(kind, xml) {
    const list = this[kind]
    const seen = this.parts[kind]
    if (!seen.has(xml)) {
      seen.set(xml, list.length)
      list.push(xml)
    }
    return seen.get(xml)
  }

  /** The style's number in the workbook, made the first time it is asked for. */
  add(style) {
    if (!style) return 0
    const key = JSON.stringify(style)
    if (this.known.has(key)) return this.known.get(key)
    const fontId = style.font ? this.part('fonts', fontXml(style.font)) : 0
    const fillId = style.fill ? this.part('fills', fillXml(style.fill)) : 0
    const borderId = style.border ? this.part('borders', borderXml(style.border)) : 0
    const alignment = alignmentXml(style.align)
    const xf =
      `<xf numFmtId="0" fontId="${fontId}" fillId="${fillId}" borderId="${borderId}" xfId="0"` +
      (style.font ? ' applyFont="1"' : '') +
      (style.fill ? ' applyFill="1"' : '') +
      (style.border ? ' applyBorder="1"' : '') +
      (alignment ? ` applyAlignment="1">${alignment}</xf>` : '/>')
    const id = this.xfs.length
    this.xfs.push(xf)
    this.known.set(key, id)
    return id
  }

  xml() {
    return (
      '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
      '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
      `<fonts count="${this.fonts.length}">${this.fonts.join('')}</fonts>` +
      `<fills count="${this.fills.length}">${this.fills.join('')}</fills>` +
      `<borders count="${this.borders.length}">${this.borders.join('')}</borders>` +
      '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' +
      `<cellXfs count="${this.xfs.length}">${this.xfs.join('')}</cellXfs>` +
      '</styleSheet>'
    )
  }
}

/* ---- Cells --------------------------------------------------------------------------- */

/**
 * A run of a cell's text in its own font: { text, b, i, sz, color }.
 *
 * @typedef {{ text: string, b?: boolean, i?: boolean, sz?: number, color?: string }} Run
 */

function runsXml(runs) {
  return runs
    .filter((run) => `${run.text ?? ''}` !== '')
    .map(
      (run) =>
        '<r><rPr>' +
        (run.b ? '<b/>' : '') +
        (run.i ? '<i/>' : '') +
        `<sz val="${run.sz ?? 10}"/><color rgb="FF${run.color ?? PAPER.text}"/><rFont val="${FONT_NAME}"/>` +
        `</rPr><t xml:space="preserve">${escapeXml(run.text)}</t></r>`,
    )
    .join('')
}

/**
 * A cell: a value, a run of texts in their own fonts, or neither (a cell
 * that is only its look, to be drawn).
 *
 * @param {{ v?: string|number, runs?: Run[] }|string|number|null|undefined} cell
 */
function cellXml(cell, ref, style) {
  const s = style ? ` s="${style}"` : ''
  const value = cell !== null && typeof cell === 'object' ? cell.v : cell
  if (cell && typeof cell === 'object' && Array.isArray(cell.runs) && cell.runs.length) {
    return `<c r="${ref}" t="inlineStr"${s}><is>${runsXml(cell.runs)}</is></c>`
  }
  if (typeof value === 'number' && Number.isFinite(value)) {
    return `<c r="${ref}"${s}><v>${value}</v></c>`
  }
  if (value === null || value === undefined || value === '')
    return style ? `<c r="${ref}"${s}/>` : ''
  return `<c r="${ref}" t="inlineStr"${s}><is><t xml:space="preserve">${escapeXml(value)}</t></is></c>`
}

/* ---- Sheets ------------------------------------------------------------------------------- */

/**
 * A table: a header row and rows below it, frozen under the header.
 *
 * @typedef {{ name: string, header: Array<string>, rows: Array<Array<string|number>>, widths?: number[], rtl?: boolean }} TableSheet
 */

/**
 * A sheet laid out cell by cell: each cell its value or its runs of text and
 * its look; cells merged across columns or down rows; rows of their own
 * height; the first rows and columns held in place; printed on A4 on its
 * side, as wide as the page, with its first rows on every page; Excel's
 * grid hidden (`grid: false`) where the cells draw their own lines; and
 * ranges of numbers kept as text on purpose (a university number), which
 * Excel then does not flag.
 *
 * @typedef {{
 *   name: string,
 *   rtl?: boolean,
 *   cells: Array<Array<{ v?: string|number, runs?: Run[], s?: CellStyle }|null>>,
 *   merges?: Array<[number, number, number, number]>,
 *   widths?: number[],
 *   heights?: Record<number, number>,
 *   freeze?: { rows?: number, columns?: number },
 *   print?: { landscape?: boolean, fitWidth?: boolean, repeatRows?: number },
 *   grid?: boolean,
 *   numbersAsText?: Array<[number, number, number, number]>,
 * }} CellSheet
 */

function tableAsCells(sheet) {
  const rows = [sheet.header ?? [], ...(sheet.rows ?? [])]
  const widths = (sheet.widths ?? []).length
    ? sheet.widths
    : (sheet.header ?? []).map((_, column) =>
        Math.min(48, Math.max(8, ...rows.map((row) => `${row[column] ?? ''}`.length + 2))),
      )
  return {
    rows: rows.map((row, r) => row.map((value) => ({ v: value, xf: r === 0 ? 1 : 2 }))),
    widths,
    freeze: { rows: 1, columns: 0 },
    merges: [],
    heights: {},
  }
}

function sheetXml(sheet, styles) {
  const laid = sheet.cells
    ? {
        rows: sheet.cells.map((row) =>
          (row ?? []).map((cell) =>
            cell ? { ...cell, xf: cell.s ? styles.add(cell.s) : 0 } : null,
          ),
        ),
        widths: sheet.widths ?? [],
        freeze: sheet.freeze ?? {},
        merges: sheet.merges ?? [],
        heights: sheet.heights ?? {},
      }
    : tableAsCells(sheet)

  const cols = laid.widths
    .map((width, i) => `<col min="${i + 1}" max="${i + 1}" width="${width}" customWidth="1"/>`)
    .join('')
  const data = laid.rows
    .map((row, r) => {
      const cells = row
        .map((cell, c) => (cell ? cellXml(cell, cellRef(r, c), cell.xf) : ''))
        .join('')
      const height = laid.heights[r]
      const ht = height ? ` ht="${height}" customHeight="1"` : ''
      return `<row r="${r + 1}"${ht}>${cells}</row>`
    })
    .join('')

  const frozenRows = laid.freeze.rows ?? 0
  const frozenColumns = laid.freeze.columns ?? 0
  let pane = ''
  if (frozenRows || frozenColumns) {
    const active =
      frozenRows && frozenColumns ? 'bottomRight' : frozenRows ? 'bottomLeft' : 'topRight'
    pane =
      '<pane' +
      (frozenColumns ? ` xSplit="${frozenColumns}"` : '') +
      (frozenRows ? ` ySplit="${frozenRows}"` : '') +
      ` topLeftCell="${cellRef(frozenRows, frozenColumns)}" activePane="${active}" state="frozen"/>`
  }
  const rtl = sheet.rtl ? ' rightToLeft="1"' : ''
  const grid = sheet.grid === false ? ' showGridLines="0"' : ''
  const merges = laid.merges.length
    ? `<mergeCells count="${laid.merges.length}">${laid.merges
        .map(([r1, c1, r2, c2]) => `<mergeCell ref="${cellRef(r1, c1)}:${cellRef(r2, c2)}"/>`)
        .join('')}</mergeCells>`
    : ''
  const print = sheet.print ?? null
  const asText = (sheet.numbersAsText ?? [])
    .map(([r1, c1, r2, c2]) => `${cellRef(r1, c1)}:${cellRef(r2, c2)}`)
    .join(' ')
  return (
    '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
    '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
    (print?.fitWidth ? '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>' : '') +
    `<sheetViews><sheetView${rtl}${grid} workbookViewId="0">${pane}</sheetView></sheetViews>` +
    `<cols>${cols}</cols><sheetData>${data}</sheetData>${merges}` +
    (print
      ? '<pageMargins left="0.3" right="0.3" top="0.4" bottom="0.4" header="0.2" footer="0.2"/>' +
        `<pageSetup paperSize="9" orientation="${print.landscape ? 'landscape' : 'portrait'}"` +
        (print.fitWidth ? ' fitToWidth="1" fitToHeight="0"' : '') +
        '/>'
      : '') +
    (asText
      ? `<ignoredErrors><ignoredError sqref="${asText}" numberStoredAsText="1"/></ignoredErrors>`
      : '') +
    '</worksheet>'
  )
}

/**
 * A sheet's name: at most 31 characters and none of []:*?/\ . A longer one
 * keeps its start and its end — "Networks and Computer Systems · Year 2" is
 * told from "… · Year 3" by its end, which cutting it short would lose.
 */
function sheetName(value, fallback) {
  const name = `${value || ''}`
    .replace(/[[\]:*?/\\]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
  if (!name) return fallback
  return name.length <= 31 ? name : `${name.slice(0, 17).trimEnd()}…${name.slice(-13).trimStart()}`
}

/**
 * A workbook of sheets, as the bytes of an .xlsx file: tables (a header and
 * rows) or sheets laid out cell by cell.
 *
 * @param {Array<TableSheet|CellSheet>} sheets
 * @returns {Promise<Uint8Array>}
 */
export async function buildXlsx(sheets) {
  // Not repeated either: a second of the same name is numbered.
  const used = new Set()
  const names = sheets.map((sheet, i) => {
    let name = sheetName(sheet.name, `Sheet${i + 1}`)
    for (let n = 2; used.has(name); n += 1) name = `${name.slice(0, 27).trimEnd()} (${n})`
    used.add(name)
    return name
  })

  const styles = new StyleBook()
  const sheetFiles = sheets.map((sheet, i) => ({
    name: `xl/worksheets/sheet${i + 1}.xml`,
    data: sheetXml(sheet, styles),
  }))

  // The first rows of a sheet printed on every page it takes.
  const titles = sheets
    .map((sheet, i) =>
      sheet.print?.repeatRows
        ? `<definedName name="_xlnm.Print_Titles" localSheetId="${i}">'${names[i].replace(/'/g, "''")}'!$1:$${sheet.print.repeatRows}</definedName>`
        : '',
    )
    .join('')

  const files = [
    {
      name: '[Content_Types].xml',
      data:
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' +
        '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' +
        '<Default Extension="xml" ContentType="application/xml"/>' +
        '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' +
        '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' +
        sheets
          .map(
            (_, i) =>
              `<Override PartName="/xl/worksheets/sheet${i + 1}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>`,
          )
          .join('') +
        '</Types>',
    },
    {
      name: '_rels/.rels',
      data:
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
        '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' +
        '</Relationships>',
    },
    {
      name: 'xl/workbook.xml',
      data:
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' +
        `<sheets>${names
          .map(
            (name, i) => `<sheet name="${escapeXml(name)}" sheetId="${i + 1}" r:id="rId${i + 1}"/>`,
          )
          .join('')}</sheets>` +
        (titles ? `<definedNames>${titles}</definedNames>` : '') +
        '</workbook>',
    },
    {
      name: 'xl/_rels/workbook.xml.rels',
      data:
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
        sheets
          .map(
            (_, i) =>
              `<Relationship Id="rId${i + 1}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet${i + 1}.xml"/>`,
          )
          .join('') +
        `<Relationship Id="rId${sheets.length + 1}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>` +
        '</Relationships>',
    },
    { name: 'xl/styles.xml', data: styles.xml() },
    ...sheetFiles,
  ]

  return zip(files)
}

/** Hands a file to the browser to save. */
export function saveBytes(bytes, filename, type) {
  const blob = new Blob([bytes], { type })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  document.body.appendChild(link)
  link.click()
  link.remove()
  // A large file is read after the click: let it go a minute later, not at once.
  setTimeout(() => URL.revokeObjectURL(url), 60_000)
}

export const XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
