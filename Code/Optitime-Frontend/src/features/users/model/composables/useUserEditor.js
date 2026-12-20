import { EMPLOYEE_NUMBER_PATTERN } from '@/lib/employeeNumbers'
import { passwordProblem } from '@/features/account/lib/passwordRules'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { parentOptions } from '@/features/organization/lib/units'
import { useToast } from 'vue-toastification'
import { usersService } from '@/features/users/api/users.service'
import {
  EMAIL_PATTERN,
  PHONE_PATTERN,
  PROFILE_ROLES,
  USERNAME_PATTERN,
  generatePassword,
} from '@/features/users/lib/userDirectory'
import { userErrorKey } from '@/features/users/lib/userErrors'
import { useAuthStore } from '@/store/auth.store'
import { copyText } from '@/lib/copyText'
import { codeText } from '@/lib/names'

const KEY = 'pages.usersManagement.editor'

/** Roles bound to a profile record, or to the admission portal: never an extra role. */
const NOT_ASSIGNABLE_EXTRA = [...PROFILE_ROLES, 'applicant']

/** The reaches a role at each level may be given (the server's rule). */
const SCOPES_BY_LEVEL = {
  global: ['global'],
  self: ['global'],
  faculty: ['global', 'faculty'],
  department: ['global', 'faculty', 'department'],
}

function emptyDraft() {
  return {
    name: '',
    name_en: '',
    email: '',
    phone: '',
    username: '',
    employee_number: '',
    password: '',
    must_change_password: true,
    role_id: '',
    faculty_id: '',
    department_id: '',
    administrative_unit_id: '',
    status: 'active',
  }
}

function snapshot(value) {
  return JSON.stringify(value)
}

let rowSeed = 0
function rowKey() {
  rowSeed += 1
  return `a${rowSeed}`
}

function dayOf(value) {
  if (!value) return ''
  const text = String(value)
  return /^\d{4}-\d{2}-\d{2}/.test(text) ? text.slice(0, 10) : ''
}

/**
 * State for the account panel. Returned as one reactive object so the panel
 * takes it as a single prop and calls its methods.
 *
 * Rules that shape it, all enforced on the server as well: an administrator
 * may not switch off, demote or delete their own account; an instructor's or
 * student's role belongs to their own page; a role is only given a reach at
 * its level or wider; the role an account opens in is one of those it holds.
 * `onSaved` is called once something was.
 */
export function useUserEditor({ assignableRoles, roles, faculties, units, canUpdate, onSaved }) {
  const authStore = useAuthStore()
  const { t, locale } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const mode = ref('create')
  const view = ref(null)
  const draft = reactive(emptyDraft())
  const baseline = ref('')
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  const confirmingDiscard = ref(false)
  const passwordShown = ref(false)
  // Set when the panel generated the password, so it can be copied once.
  const generated = ref('')

  /* ---- Roles and reach (existing accounts) -------------------------------- */
  const assignments = ref([])
  const primaryRoleId = ref('')
  const rolesBaseline = ref('')
  const rolesLoading = ref(false)
  const rolesLoadFailed = ref(false)

  const readOnly = computed(() => mode.value === 'view')
  const isSelf = computed(() => Boolean(view.value?.isSelf))
  // An instructor or student keeps the role their own page gave them.
  const roleLocked = computed(() => mode.value === 'edit' && Boolean(view.value?.hasProfile))
  const statusLocked = computed(() => isSelf.value)
  const profileRoleId = computed(() => (roleLocked.value ? view.value?.user.roleId : ''))

  const roleOptions = computed(() => {
    if (!roleLocked.value) return assignableRoles.value
    // Show the account's own role, even though it cannot be changed here.
    const own = roles.value.find((role) => role.id === draft.role_id)
    return own ? [own] : assignableRoles.value
  })

  /** Roles that can be added beside the primary one. */
  const extraRoleOptions = computed(() =>
    roles.value.filter((role) => !NOT_ASSIGNABLE_EXTRA.includes(role.code)),
  )

  function roleById(id) {
    return roles.value.find((role) => role.id === id) ?? null
  }

  function scopesFor(roleId) {
    const level = roleById(roleId)?.scope_level ?? 'global'
    return SCOPES_BY_LEVEL[level] ?? ['global']
  }

  /** The units a staff account can work in, indented by where they sit. */
  const unitsKnown = computed(() => (units?.value || []).length > 0)
  const unitOptions = computed(() => parentOptions(units?.value || [], locale.value, ''))
  // Only staff work in a unit; a student's account never shows the field.
  const staffAccount = computed(() => (view.value?.user?.userType ?? 'staff') === 'staff')

  const departmentOptions = computed(() => {
    const list = faculties.value || []
    if (draft.faculty_id) {
      const faculty = list.find((item) => item.id === draft.faculty_id)
      return (faculty?.departments ?? []).map((department) => ({
        id: department.id,
        entity: department,
        faculty,
      }))
    }
    return list.flatMap((faculty) =>
      (faculty.departments ?? []).map((department) => ({
        id: department.id,
        entity: department,
        faculty,
      })),
    )
  })

  function load(values, nextMode, target) {
    mode.value = nextMode
    view.value = target
    Object.assign(draft, emptyDraft(), values)
    baseline.value = snapshot(draft)
    attempted.value = false
    serverError.value = ''
    confirmingDiscard.value = false
    passwordShown.value = false
    generated.value = ''
    assignments.value = []
    primaryRoleId.value = ''
    rolesBaseline.value = ''
    rolesLoadFailed.value = false
    open.value = true
  }

  function openCreate() {
    load({ role_id: assignableRoles.value[0]?.id ?? '' }, 'create', null)
  }

  function openUser(target) {
    const user = target.user
    load(
      {
        name: user.name,
        name_en: user.nameEn,
        email: user.email,
        phone: user.phone,
        username: user.username,
        employee_number: user.employeeNumber || '',
        password: '',
        // A new password given to somebody else is temporary; one's own is not.
        must_change_password: !target.isSelf,
        role_id: user.roleId,
        faculty_id: user.facultyId,
        department_id: user.departmentId,
        administrative_unit_id: user.unitId || '',
        status: user.status,
      },
      canUpdate.value ? 'edit' : 'view',
      target,
    )
    loadRoles(target.id)
  }

  async function loadRoles(id) {
    rolesLoading.value = true
    rolesLoadFailed.value = false
    try {
      const data = await usersService.getUserRoles(id)
      assignments.value = (data?.assignments ?? []).map((row) => ({
        key: rowKey(),
        role_id: row.role_id,
        scope_type: row.scope_type || 'global',
        scope_id: row.scope_id || '',
        starts_at: dayOf(row.starts_at),
        ends_at: dayOf(row.ends_at),
        in_force: row.in_force !== false,
      }))
      primaryRoleId.value = data?.primary_role_id ?? view.value?.user.roleId ?? ''
      rolesBaseline.value = rolesSnapshot()
    } catch {
      rolesLoadFailed.value = true
    } finally {
      rolesLoading.value = false
    }
  }

  function rolesSnapshot() {
    return snapshot({
      primary: primaryRoleId.value,
      rows: assignments.value.map(({ role_id, scope_type, scope_id, starts_at, ends_at }) => ({
        role_id,
        scope_type,
        scope_id: scope_type === 'global' ? '' : scope_id,
        starts_at,
        ends_at,
      })),
    })
  }

  /* ---- Editing the fields ------------------------------------------------- */

  function setField(field, value) {
    if (readOnly.value) return
    if (field === 'employee_number') value = codeText(value)
    if (field === 'role_id' && roleLocked.value) return
    if (field === 'status' && statusLocked.value) return
    if (field === 'faculty_id') {
      draft.faculty_id = value
      // Keep the department only while it still belongs to the chosen faculty.
      const stillThere = departmentOptions.value.some((option) => option.id === draft.department_id)
      if (!stillThere) draft.department_id = ''
      serverError.value = ''
      return
    }
    if (field === 'department_id') {
      draft.department_id = value
      const parent = (faculties.value || []).find((faculty) =>
        (faculty.departments ?? []).some((department) => department.id === value),
      )
      if (parent) draft.faculty_id = parent.id
      serverError.value = ''
      return
    }
    draft[field] = value
    if (field === 'password') generated.value = ''
    serverError.value = ''
  }

  /* ---- Editing the roles -------------------------------------------------- */

  function isLockedRow(row) {
    return Boolean(profileRoleId.value) && row.role_id === profileRoleId.value
  }

  function addAssignment() {
    if (readOnly.value) return
    const taken = new Set(assignments.value.map((row) => row.role_id))
    const next =
      extraRoleOptions.value.find((role) => !taken.has(role.id)) ?? extraRoleOptions.value[0]
    assignments.value = [
      ...assignments.value,
      {
        key: rowKey(),
        role_id: next?.id ?? '',
        scope_type: 'global',
        scope_id: '',
        starts_at: '',
        ends_at: '',
        in_force: true,
      },
    ]
    serverError.value = ''
  }

  function removeAssignment(key) {
    if (readOnly.value) return
    const row = assignments.value.find((item) => item.key === key)
    if (!row || isLockedRow(row)) return
    assignments.value = assignments.value.filter((item) => item.key !== key)
    // The primary role must stay one of those held.
    if (!assignments.value.some((item) => item.role_id === primaryRoleId.value)) {
      primaryRoleId.value = assignments.value[0]?.role_id ?? ''
    }
    serverError.value = ''
  }

  function setAssignment(key, field, value) {
    if (readOnly.value) return
    assignments.value = assignments.value.map((row) => {
      if (row.key !== key) return row
      if (field === 'role_id' && isLockedRow(row)) return row
      const next = { ...row, [field]: value }
      if (field === 'role_id') {
        // A reach the new role cannot have falls back to the whole university.
        if (!scopesFor(value).includes(next.scope_type)) {
          next.scope_type = 'global'
          next.scope_id = ''
        }
        if (primaryRoleId.value === row.role_id) primaryRoleId.value = value
      }
      if (field === 'scope_type') next.scope_id = ''
      return next
    })
    serverError.value = ''
  }

  function setPrimary(roleId) {
    if (readOnly.value || roleLocked.value) return
    primaryRoleId.value = roleId
    serverError.value = ''
  }

  /* ---- Password helpers --------------------------------------------------- */

  function toggleReveal() {
    if (draft.password) passwordShown.value = !passwordShown.value
  }

  function suggestPassword() {
    if (readOnly.value) return
    draft.password = generatePassword()
    generated.value = draft.password
    passwordShown.value = true
  }

  async function copyPassword() {
    if (!draft.password) return
    if (await copyText(draft.password)) toast.success(t(`${KEY}.passwordCopied`))
    // Refused: the password stays visible to copy by hand.
    else passwordShown.value = true
  }

  /* ---- Validation --------------------------------------------------------- */

  const assignmentErrors = computed(() => {
    const found = {}
    const seen = new Set()
    for (const row of assignments.value) {
      const messages = []
      if (!row.role_id) messages.push(t(`${KEY}.roles.errors.roleRequired`))
      if (row.scope_type !== 'global' && !row.scope_id) {
        messages.push(t(`${KEY}.roles.errors.scopeRequired`))
      }
      if (row.starts_at && row.ends_at && row.ends_at <= row.starts_at) {
        messages.push(t(`${KEY}.roles.errors.period`))
      }
      const identity = `${row.role_id}|${row.scope_type}|${row.scope_id}`
      if (seen.has(identity)) messages.push(t(`${KEY}.roles.errors.duplicate`))
      seen.add(identity)
      if (messages.length) found[row.key] = messages[0]
    }
    return found
  })

  const errors = computed(() => {
    const found = {}
    if (!draft.name.trim()) found.name = t(`${KEY}.errors.nameRequired`)
    const email = draft.email.trim()
    if (!email) found.email = t(`${KEY}.errors.emailRequired`)
    else if (!EMAIL_PATTERN.test(email)) found.email = t(`${KEY}.errors.emailFormat`)
    const number = codeText(draft.employee_number)
    if (number && !EMPLOYEE_NUMBER_PATTERN.test(number)) {
      found.employee_number = t(`${KEY}.errors.employeeNumberFormat`)
    }
    if (draft.username.trim() && !USERNAME_PATTERN.test(draft.username.trim())) {
      found.username = t(`${KEY}.errors.usernameFormat`)
    }
    if (draft.phone.trim() && !PHONE_PATTERN.test(draft.phone.trim())) {
      found.phone = t(`${KEY}.errors.phoneFormat`)
    }
    if (mode.value === 'create' && !draft.role_id) found.role_id = t(`${KEY}.errors.roleRequired`)

    const needsPassword = mode.value === 'create'
    if (needsPassword && !draft.password) found.password = t(`${KEY}.errors.passwordRequired`)
    else if (draft.password) {
      const problem = passwordProblem(t, draft.password)
      if (problem) found.password = problem
    }
    if (mode.value === 'edit' && Object.keys(assignmentErrors.value).length) {
      found.assignments = t(`${KEY}.roles.errors.fixRows`)
    }
    if (
      mode.value === 'edit' &&
      !rolesLoadFailed.value &&
      !assignments.value.length &&
      !rolesLoading.value
    ) {
      found.assignments = t(`${KEY}.roles.errors.atLeastOne`)
    }
    return found
  })

  // Missing fields are pointed out on the first save; malformed ones as typed.
  const visibleErrors = computed(() => {
    if (attempted.value) return errors.value
    const eager = {}
    for (const field of ['email', 'username', 'employee_number', 'phone']) {
      if (draft[field] && errors.value[field]) eager[field] = errors.value[field]
    }
    return eager
  })

  const valid = computed(() => Object.keys(errors.value).length === 0)
  const profileDirty = computed(() => open.value && snapshot(draft) !== baseline.value)
  const rolesDirty = computed(
    () =>
      mode.value === 'edit' &&
      Boolean(rolesBaseline.value) &&
      rolesSnapshot() !== rolesBaseline.value,
  )
  const dirty = computed(() => profileDirty.value || rolesDirty.value)
  const changingRole = computed(
    () =>
      mode.value === 'edit' && rolesDirty.value && primaryRoleId.value !== view.value?.user.roleId,
  )
  const deactivating = computed(
    () =>
      mode.value === 'edit' &&
      ['inactive', 'suspended'].includes(draft.status) &&
      view.value?.user.status !== draft.status,
  )

  function requestClose() {
    if (saving.value) return
    if (dirty.value && !readOnly.value) {
      confirmingDiscard.value = true
      return
    }
    open.value = false
  }

  function discard() {
    confirmingDiscard.value = false
    open.value = false
  }

  function keepEditing() {
    confirmingDiscard.value = false
  }

  async function save() {
    if (readOnly.value || saving.value) return
    attempted.value = true
    if (!valid.value) return
    if (mode.value === 'edit' && !dirty.value) {
      open.value = false
      return
    }

    saving.value = true
    serverError.value = ''
    try {
      if (mode.value === 'create') {
        await usersService.saveUser(null, draft, { withUnit: unitsKnown.value })
      } else {
        if (profileDirty.value) {
          await usersService.saveUser(view.value.id, draft, { withUnit: unitsKnown.value })
          baseline.value = snapshot(draft)
        }
        if (rolesDirty.value) {
          await usersService.saveUserRoles(view.value.id, {
            assignments: assignments.value,
            primaryRoleId: primaryRoleId.value,
          })
          rolesBaseline.value = rolesSnapshot()
        }
      }
      toast.success(
        t(`pages.usersManagement.toasts.${mode.value === 'edit' ? 'saved' : 'created'}`),
      )
      onSaved()
      // Changing your own name, e-mail or roles should show up in the shell at once.
      if (isSelf.value) await authStore.restoreSession()
      open.value = false
    } catch (error) {
      serverError.value =
        error?.code === 'AUTH_STEP_UP_REQUIRED'
          ? t(`${KEY}.roles.errors.needsConfirmation`)
          : t(userErrorKey(error))
    } finally {
      saving.value = false
    }
  }

  return reactive({
    open,
    mode,
    view,
    draft,
    readOnly,
    isSelf,
    roleLocked,
    statusLocked,
    roleOptions,
    extraRoleOptions,
    departmentOptions,
    unitsKnown,
    unitOptions,
    staffAccount,
    assignments,
    primaryRoleId,
    rolesLoading,
    rolesLoadFailed,
    assignmentErrors,
    errors: visibleErrors,
    valid,
    dirty,
    profileDirty,
    rolesDirty,
    changingRole,
    deactivating,
    saving,
    serverError,
    confirmingDiscard,
    passwordShown,
    generated,
    scopesFor,
    roleById,
    isLockedRow,
    openCreate,
    openUser,
    setField,
    addAssignment,
    removeAssignment,
    setAssignment,
    setPrimary,
    toggleReveal,
    suggestPassword,
    copyPassword,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}
