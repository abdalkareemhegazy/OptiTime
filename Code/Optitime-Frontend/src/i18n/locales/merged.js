const isGroup = (value) => value !== null && typeof value === 'object' && !Array.isArray(value)

function join(into, from) {
  for (const [key, value] of Object.entries(from)) {
    if (isGroup(value)) join((into[key] = isGroup(into[key]) ? into[key] : {}), value)
    else into[key] = value
  }
  return into
}

/** A language's files as one set of words, whichever of them says each. */
export const merged = (files) =>
  Object.keys(files)
    .sort()
    .reduce((words, path) => join(words, files[path]), {})
