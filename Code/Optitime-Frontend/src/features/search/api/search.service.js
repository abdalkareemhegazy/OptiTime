import { apiJson } from '@/api/client'

/**
 * One search across everything the signed-in person may see.
 *
 * The server decides what a person is allowed to find; this only asks. The
 * request carries an `AbortSignal`, because somebody typing quickly starts a
 * new search before the one before it has answered and the older answer must
 * not be the one that lands.
 */
export async function searchEverything(term, { signal } = {}) {
  const { data } = await apiJson(`/search?q=${encodeURIComponent(term)}`, {
    skipLoading: true,
    signal,
  })

  return {
    term: `${data?.term ?? ''}`,
    groups: Array.isArray(data?.groups) ? data.groups : [],
    total: Number(data?.total) || 0,
    minLength: Number(data?.min_length) || 2,
  }
}

export const searchService = { searchEverything }
