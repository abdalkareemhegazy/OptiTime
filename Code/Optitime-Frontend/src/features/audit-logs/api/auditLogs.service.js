import { apiJson } from '@/api/client'
import { DEFAULT_PER_PAGE, decorateRow } from '@/features/audit-logs/lib/auditCatalogue'

export { DEFAULT_PER_PAGE }

/**
 * One page of the audit trail.
 *
 * Searching, filtering and counting all happen on the server: the trail grows
 * without end, so the totals shown have to cover the whole history rather than
 * the rows in hand.
 */
export const auditLogsService = {
  /**
   * How much has arrived since the mark the caller keeps.
   *
   * With no mark the server answers zero rather than the size of the whole
   * trail, so a first look settles quietly instead of showing a count of
   * everything that ever happened.
   *
   * @param {string} since ISO timestamp of the last entry already seen
   */
  async getNewCount(since = '') {
    const params = new URLSearchParams()
    if (since) params.set('since', since)
    const query = params.toString()

    const { data } = await apiJson(`/admin/audit-logs/new-count${query ? `?${query}` : ''}`, {
      skipLoading: true,
    })

    return {
      count: Number(data?.count) || 0,
      warning: Number(data?.warning) || 0,
      error: Number(data?.error) || 0,
      latestAt: data?.latest_at ? String(data.latest_at) : '',
    }
  },

  /**
   * @param {{
   *   page?: number, perPage?: number, eventType?: string, module?: string,
   *   actorId?: string, from?: string, to?: string, search?: string
   * }} query
   */
  async getAuditLogs({
    page = 1,
    perPage = DEFAULT_PER_PAGE,
    eventType = 'all',
    module = 'all',
    actorId = 'all',
    from = '',
    to = '',
    search = '',
  } = {}) {
    const params = new URLSearchParams({ page: String(page), per_page: String(perPage) })
    if (eventType && eventType !== 'all') params.set('event_type', eventType)
    if (module && module !== 'all') params.set('module', module)
    if (actorId && actorId !== 'all') params.set('actor_id', actorId)
    if (from) params.set('from', from)
    if (to) params.set('to', to)
    if (search.trim()) params.set('q', search.trim())

    const { data } = await apiJson(`/admin/audit-logs?${params}`)

    return {
      rows: Array.isArray(data?.data) ? data.data.map(decorateRow) : [],
      meta: {
        page: Number(data?.meta?.current_page) || 1,
        pages: Number(data?.meta?.last_page) || 1,
        perPage: Number(data?.meta?.per_page) || perPage,
        total: Number(data?.meta?.total) || 0,
      },
      summary: {
        total: Number(data?.summary?.total) || 0,
        success: Number(data?.summary?.success) || 0,
        info: Number(data?.summary?.info) || 0,
        warning: Number(data?.summary?.warning) || 0,
        error: Number(data?.summary?.error) || 0,
        today: Number(data?.summary?.today) || 0,
        actors: Number(data?.summary?.actors) || 0,
      },
      modules: Array.isArray(data?.modules) ? data.modules.filter(Boolean) : [],
      actors: Array.isArray(data?.actors)
        ? data.actors
            .filter((actor) => actor?.id)
            .map((actor) => ({
              id: String(actor.id),
              name: String(actor.name ?? '').trim() || String(actor.email ?? ''),
              email: String(actor.email ?? ''),
            }))
        : [],
    }
  },
}
