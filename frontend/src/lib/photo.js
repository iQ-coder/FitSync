/*
 * Turns any picture into a small square JPEG on this device, before it is uploaded.
 * Drawing it again also drops hidden data such as the place where it was taken.
 */
const SIDE = 512

export async function squarePhoto(file) {
  const bitmap = await createImageBitmap(file)
  const side = Math.min(bitmap.width, bitmap.height)
  const canvas = document.createElement('canvas')
  canvas.width = SIDE
  canvas.height = SIDE
  const ctx = canvas.getContext('2d')
  ctx.fillStyle = '#fff' // behind transparent pictures
  ctx.fillRect(0, 0, SIDE, SIDE)
  ctx.drawImage(bitmap, (bitmap.width - side) / 2, (bitmap.height - side) / 2, side, side, 0, 0, SIDE, SIDE)
  bitmap.close?.()
  const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.85))
  if (!blob) throw new Error('No picture')
  return blob
}
