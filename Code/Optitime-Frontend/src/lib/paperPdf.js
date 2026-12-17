/**
 * A document of the system as an A4 PDF: its pages drawn one after another
 * on one canvas (lib/paperPage.js), each under the navy band with the
 * system's mark and the institution's name, and over its foot.
 */
import { ink } from '@/lib/paper'
import {
  PAGE,
  SYSTEM,
  fontsReady,
  markPicture,
  paintBand,
  paintFoot,
  penFor,
} from '@/lib/paperPage'

/** Dots of the canvas to each of the page's, so print stays sharp. */
const SCALE = 2
/** What is left clear under the band. */
const CLEAR = 14

/** Between two pages of a long document the screen has its turn. */
const breath = () => new Promise((resolve) => window.setTimeout(resolve))

/**
 * @param {{
 *   title: string,
 *   about?: string,
 *   landscape?: boolean,
 *   rtl: boolean,
 *   texts: { institution: string, heading: string, generated: string, page: (n: number, of: number) => string },
 *   lay: (pen: any, room: { top: number, bottom: number }) => { count: number, paint: (pen: any, page: number) => void },
 * }} document `lay` says how many pages it comes to and paints one, from `top` down to `bottom`;
 *   `about` is what the foot of each says it is of
 * @param {string} fileName
 */
export async function savePdf(
  { title, about = title, landscape = false, rtl, texts, lay },
  fileName,
) {
  await fontsReady()
  const [mark, { jsPDF }] = await Promise.all([markPicture(), import('jspdf')])
  const width = landscape ? PAGE.long : PAGE.short
  const height = landscape ? PAGE.short : PAGE.long

  const canvas = document.createElement('canvas')
  canvas.width = width * SCALE
  canvas.height = height * SCALE
  const ctx = canvas.getContext('2d')
  ctx.scale(SCALE, SCALE)
  const pen = penFor(ctx, { width, rtl })
  const { count, paint } = lay(pen, {
    top: PAGE.pad + PAGE.band + CLEAR,
    bottom: height - PAGE.pad - PAGE.foot,
  })

  const orientation = landscape ? 'landscape' : 'portrait'
  const pdf = new jsPDF({ orientation, unit: 'mm', format: 'a4', compress: true })
  pdf.setProperties({ title, subject: texts.heading, creator: SYSTEM })
  const { pageSize } = pdf.internal
  for (let page = 0; page < count; page += 1) {
    ctx.fillStyle = ink('white')
    ctx.fillRect(0, 0, width, height)
    paintBand(pen, { ...texts, mark, page: texts.page(page + 1, count) })
    paint(pen, page)
    paintFoot(pen, { about, height })
    if (page) pdf.addPage('a4', orientation)
    const picture = canvas.toDataURL('image/jpeg', 0.92)
    pdf.addImage(picture, 'JPEG', 0, 0, pageSize.getWidth(), pageSize.getHeight())
    await breath()
  }
  pdf.save(`${fileName}.pdf`)
}
