/**
 * The squares and bars of labels read by the browser itself, where it can
 * (BarcodeDetector) and the page may use the camera: elsewhere tags are typed,
 * or read by a scanner that types.
 */
const FORMATS = ['qr_code', 'code_128', 'code_39']

export const readsSquares = () =>
  'BarcodeDetector' in window && Boolean(navigator.mediaDevices?.getUserMedia)

/** @returns {(video: HTMLVideoElement) => Promise<string[]>} what is written in those in sight */
export function squareReader() {
  const detector = new window.BarcodeDetector({ formats: FORMATS })
  return async (video) => (await detector.detect(video)).map((code) => code.rawValue)
}
