import { apiBlob, apiJson } from '@/api/client'

/** The import and export centres. */
export const importsService = {
  async getTypes() {
    const { data } = await apiJson('/imports/types', { skipLoading: true })
    return Array.isArray(data) ? data : []
  },

  async list() {
    const { data } = await apiJson('/imports', { skipLoading: true })
    return Array.isArray(data) ? data : []
  },

  async get(id) {
    const { data } = await apiJson(`/imports/${encodeURIComponent(id)}`)
    return data
  },

  /** Uploads the file; the answer carries the suggested mapping and the first rows. */
  async upload(type, file) {
    const body = new FormData()
    body.append('type', type)
    body.append('file', file)
    const { data } = await apiJson('/imports', { method: 'POST', body })
    return data
  },

  async check(id, mapping, options) {
    const { data } = await apiJson(`/imports/${encodeURIComponent(id)}/mapping`, {
      method: 'POST',
      json: { mapping, options },
    })
    return data
  },

  async commit(id) {
    const { data } = await apiJson(`/imports/${encodeURIComponent(id)}/commit`, { method: 'POST' })
    return data
  },

  async cancel(id) {
    const { data } = await apiJson(`/imports/${encodeURIComponent(id)}/cancel`, {
      method: 'POST',
    })
    return data
  },

  async template(type) {
    return apiBlob(`/imports/templates/${encodeURIComponent(type)}`, {
      fileName: `optitime-${type}-template.xlsx`,
    })
  },

  async errorReport(item) {
    return apiBlob(`/imports/${encodeURIComponent(item.id)}/errors`, {
      fileName: `${item.number}-errors.xlsx`,
    })
  },
}

export const exportsService = {
  async getTypes() {
    const { data } = await apiJson('/exports/types', { skipLoading: true })
    return Array.isArray(data) ? data : []
  },

  async list() {
    const { data } = await apiJson('/exports', { skipLoading: true })
    return Array.isArray(data) ? data : []
  },

  async create(type, format, params = {}) {
    const { data } = await apiJson('/exports', { method: 'POST', json: { type, format, params } })
    return data
  },

  /** A short-lived signed link to the file. */
  async link(id) {
    const { data } = await apiJson(`/exports/${encodeURIComponent(id)}/download`)
    return data
  },

  async remove(id) {
    await apiJson(`/exports/${encodeURIComponent(id)}`, { method: 'DELETE' })
  },
}
