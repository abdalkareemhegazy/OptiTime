import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

const path = (userId) => `/admin/users/${encodeURIComponent(userId)}/details`

/** A person's own record beyond their account: read by whoever reads the accounts, kept by whoever keeps them. */
export const peopleService = {
  getDetails: (userId, get = read) => get(path(userId)),
  async saveDetails(userId, body) {
    return (await apiJson(path(userId), { method: 'PUT', json: body, skipLoading: true })).data
  },
}
