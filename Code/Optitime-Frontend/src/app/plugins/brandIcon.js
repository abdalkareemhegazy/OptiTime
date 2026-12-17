import { brandIconSvg } from '@/lib/brandIcon'

/**
 * The tab's icon tells the time, as the mark on every page does: the
 * astrolabe drawn again on every minute, and as soon as the tab is looked at
 * again (a tab out of sight is woken late). The picture for browsers that
 * take no drawing is made from the same one.
 */
export function setupBrandIcon() {
  const drawing = document.querySelector('link[rel="icon"][type="image/svg+xml"]')
  const picture = document.querySelector('link[rel="icon"][type="image/png"]')
  if (!drawing) return
  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = 64
  let timer = 0

  function draw() {
    const now = new Date()
    const href = `data:image/svg+xml,${encodeURIComponent(brandIconSvg(now, { small: true }))}`
    drawing.href = href
    if (picture) {
      const image = new Image()
      image.onload = () => {
        const pen = canvas.getContext('2d')
        pen.clearRect(0, 0, 64, 64)
        pen.drawImage(image, 0, 0, 64, 64)
        picture.href = canvas.toDataURL('image/png')
      }
      image.src = href
    }
    window.clearTimeout(timer)
    timer = window.setTimeout(draw, (60 - now.getSeconds()) * 1000 - now.getMilliseconds())
  }

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') draw()
  })
  draw()
}
