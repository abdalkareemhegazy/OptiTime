/**
 * Turns a picked image file into a small square data URL for `avatar_url`.
 *
 * The column is MySQL TEXT (64 KB) and the avatar never renders above ~92px,
 * so the image is centre-cropped and re-encoded in the browser rather than
 * uploading the original. Steps down size/quality until it fits the budget.
 */

// Leaves headroom under the 65,535-byte TEXT limit.
export const AVATAR_MAX_CHARS = 48_000

const ATTEMPTS = [
  { size: 256, quality: 0.86 },
  { size: 256, quality: 0.72 },
  { size: 192, quality: 0.72 },
  { size: 160, quality: 0.6 },
]

function loadImage(file) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file)
    const image = new Image()
    image.onload = () => {
      URL.revokeObjectURL(url)
      resolve(image)
    }
    image.onerror = () => {
      URL.revokeObjectURL(url)
      reject(new Error('decode'))
    }
    image.src = url
  })
}

function encode(image, size, quality) {
  const canvas = document.createElement('canvas')
  canvas.width = size
  canvas.height = size
  const context = canvas.getContext('2d')

  // Cover-crop: take the largest centred square from the source.
  const width = image.naturalWidth || image.width || size
  const height = image.naturalHeight || image.height || size
  const side = Math.min(width, height)
  const sx = (width - side) / 2
  const sy = (height - side) / 2

  context.imageSmoothingQuality = 'high'
  context.drawImage(image, sx, sy, side, side, 0, 0, size, size)

  // Browsers without WebP encoding silently return PNG; JPEG is far smaller.
  const webp = canvas.toDataURL('image/webp', quality)
  return webp.startsWith('data:image/webp') ? webp : canvas.toDataURL('image/jpeg', quality)
}

/**
 * @param {File} file
 * @returns {Promise<string>} data URL no longer than AVATAR_MAX_CHARS
 * @throws {Error} message 'decode' | 'budget'
 */
export async function resizeAvatar(file) {
  const image = await loadImage(file)

  for (const { size, quality } of ATTEMPTS) {
    let dataUrl
    try {
      dataUrl = encode(image, size, quality)
    } catch {
      // A tainted canvas (some SVGs in some browsers) cannot be exported.
      throw new Error('decode')
    }
    if (dataUrl.length <= AVATAR_MAX_CHARS) return dataUrl
  }

  throw new Error('budget')
}
