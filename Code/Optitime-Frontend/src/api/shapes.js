/** An answer read as what it should be: an object or a list, empty when the server sent something else. */
export const object = (value) =>
  value && typeof value === 'object' && !Array.isArray(value) ? value : {}

export const list = (value) => (Array.isArray(value) ? value : [])
