import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { detailsPayload } from '@/features/students/lib/studentDetails'

/**
 * The draft the editor holds, turned into the body the API expects.
 * `documentOnFile` is the identity document already kept, so a new kind alone
 * can be sent for it.
 */
function toApiPayload(draft, { creating, documentOnFile }) {
  const body = {
    full_name: String(draft.name ?? '').trim(),
    name_en: String(draft.name_en ?? '').trim() || null,
    phone: String(draft.phone ?? '').trim() || null,
    email: String(draft.email ?? '')
      .trim()
      .toLowerCase(),
    department_id: draft.department_id || null,
    completed_hours: Number(draft.completed_hours) || 0,
    year_level: Number(draft.year_level) || 1,
    study_status: draft.study_status,
    is_active: Boolean(draft.is_active),
  }

  // Left blank on create, the server allocates one; on edit, blank means "keep".
  const universityNumber = String(draft.university_number ?? '').trim()
  if (creating || universityNumber) body.university_number = universityNumber

  const password = String(draft.password ?? '').trim()
  if (password) body.password = password

  // Named only when chosen: left out, the server keeps the student's programme
  // or, for a new student or a new department, gives them its only open one.
  if (draft.program_id) body.program_id = draft.program_id

  return { ...body, ...detailsPayload(draft, { documentOnFile }) }
}

export const studentsService = {
  /** One student with their whole record, for their panel (which shows its own waiting state). */
  getStudent: (id, get = read) => get(`/admin/students/${id}`),

  /** Enrols a student, or saves one; `id` is their account's, which is the student's own. */
  async saveStudent(id, draft, { documentOnFile = null } = {}) {
    const { data } = await apiJson(id ? `/admin/students/${id}` : '/admin/students', {
      method: id ? 'PUT' : 'POST',
      json: toApiPayload(draft, { creating: !id, documentOnFile }),
    })
    return data
  },

  async deleteStudent(id) {
    await apiJson(`/admin/students/${id}`, { method: 'DELETE' })
  },
}
