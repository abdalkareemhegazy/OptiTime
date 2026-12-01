import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { MANAGEMENT_CODES } from '@/features/roles/lib/permissionCatalog'
import { roleErrorKey } from '@/features/roles/lib/roleErrors'
import {
  CODE_PATTERN,
  DEFAULT_ROLE_COLOR,
  codeFromName,
  roleName,
  safeColor,
} from '@/features/roles/lib/roleIdentity'
import { useRolesStore } from '@/features/roles/model/stores/roles.store'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.rolesManagement.editor'

// What every seeded role has: its dashboard, its profile and its notifications.
const STARTER_PERMISSIONS = [
  'dashboard.view',
  'profile.view',
  'profile.update',
  'notifications.view',
  'notifications.update',
]

function snapshot(draft) {
  return JSON.stringify({ ...draft, permissions: [...draft.permissions].sort() })
}

/**
 * State for the role editor panel. Returned as one reactive object so the panel
 * can take it as a single prop and call its methods.
 *
 * Modes: create, duplicate (create from a copy), edit, and view (read-only,
 * for administrators who may see roles but not change them).
 */
export function useRoleEditor({ catalog, canUpdate }) {
  const store = useRolesStore()
  const authStore = useAuthStore()
  const { t, te } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const mode = ref('create')
  const role = ref(null)
  const draft = reactive({
    code: '',
    name_ar: '',
    name_en: '',
    sidebar_color: DEFAULT_ROLE_COLOR,
    description: '',
    is_active: true,
    scope_level: 'global',
    requires_two_factor: false,
    permissions: [],
  })
  const baseline = ref('')
  const basePermissions = ref([])
  const codeTouched = ref(false)
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  const confirmingDiscard = ref(false)

  const readOnly = computed(() => mode.value === 'view')
  const editsExisting = computed(() => mode.value === 'edit' || mode.value === 'view')

  // The admin role and the editor's own role may never lose role management.
  const isGuarded = computed(
    () =>
      editsExisting.value &&
      Boolean(role.value) &&
      (role.value.code === 'admin' || role.value.code === authStore.roleKey),
  )
  const lockedCodes = computed(
    () =>
      new Set(
        isGuarded.value
          ? MANAGEMENT_CODES.filter((code) => catalog.value.codes.includes(code))
          : [],
      ),
  )
  // Parts of the app look system roles up by code.
  const codeLocked = computed(() => editsExisting.value && Boolean(role.value?.is_system))
  const activeLocked = computed(() => isGuarded.value)

  function nameIn(target, lang) {
    return roleName(target, {
      t: (key) => t(key, {}, { locale: lang }),
      te: (key) => te(key, lang),
      locale: lang,
    })
  }

  function valuesFrom(target) {
    return {
      code: target.code,
      name_ar: target.name_ar,
      name_en: target.name_en,
      sidebar_color: safeColor(target.sidebar_color),
      description: target.description ?? '',
      is_active: target.is_active,
      scope_level: target.scope_level ?? 'global',
      requires_two_factor: Boolean(target.requires_two_factor),
      permissions: [...target.permissions],
    }
  }

  function load(values, nextMode, target) {
    mode.value = nextMode
    role.value = target
    Object.assign(draft, values, {
      permissions: [...new Set([...values.permissions, ...lockedCodes.value])],
    })
    baseline.value = snapshot(draft)
    basePermissions.value = nextMode === 'edit' || nextMode === 'view' ? [...draft.permissions] : []
    codeTouched.value = nextMode === 'edit' || nextMode === 'view'
    attempted.value = false
    serverError.value = ''
    confirmingDiscard.value = false
    open.value = true
  }

  function openCreate() {
    load(
      {
        code: '',
        name_ar: '',
        name_en: '',
        sidebar_color: DEFAULT_ROLE_COLOR,
        description: '',
        is_active: true,
        scope_level: 'global',
        requires_two_factor: false,
        permissions: STARTER_PERMISSIONS.filter((code) => catalog.value.codes.includes(code)),
      },
      'create',
      null,
    )
  }

  function openRole(target) {
    load(valuesFrom(target), canUpdate.value ? 'edit' : 'view', target)
  }

  /** A code from the name, numbered when another role already has it ("lab_copy_2"). */
  function suggestCode(name) {
    const base = codeFromName(name)
    if (!base) return ''
    const taken = new Set(store.roles.map((item) => item.code))
    let code = base
    for (let n = 2; taken.has(code); n += 1) code = `${base.slice(0, 46)}_${n}`
    return code
  }

  function openDuplicate(target) {
    const values = valuesFrom(target)
    values.name_ar = `${nameIn(target, 'ar')} (${t(`${KEY}.copySuffix`, {}, { locale: 'ar' })})`
    values.name_en = `${nameIn(target, 'en')} (${t(`${KEY}.copySuffix`, {}, { locale: 'en' })})`
    values.code = suggestCode(values.name_en)
    values.is_active = true
    load(values, 'duplicate', target)
  }

  // Until the code is typed by hand it follows the English name.
  watch(
    () => draft.name_en,
    (name) => {
      if (open.value && !codeTouched.value && !editsExisting.value) draft.code = suggestCode(name)
    },
  )

  function setField(key, value) {
    if (readOnly.value) return
    if (key === 'is_active' && activeLocked.value) return
    // How far a system role reaches is part of what it is.
    if (key === 'scope_level' && codeLocked.value) return
    if (key === 'code') {
      if (codeLocked.value) return
      codeTouched.value = true
      value = String(value)
        .toLowerCase()
        .replace(/[\s-]+/g, '_')
    }
    draft[key] = value
    serverError.value = ''
  }

  function setPermissions(codes) {
    if (readOnly.value) return
    draft.permissions = [...new Set([...codes, ...lockedCodes.value])]
    serverError.value = ''
  }

  const errors = computed(() => {
    const found = {}
    if (!draft.name_ar.trim()) found.name_ar = t(`${KEY}.errors.nameArRequired`)
    if (!draft.name_en.trim()) found.name_en = t(`${KEY}.errors.nameEnRequired`)
    const code = draft.code.trim()
    const ownId = editsExisting.value ? role.value?.id : null
    if (!code) found.code = t(`${KEY}.errors.codeRequired`)
    else if (code.length < 2 || !CODE_PATTERN.test(code)) found.code = t(`${KEY}.errors.codeFormat`)
    else if (store.roles.some((item) => item.code === code && item.id !== ownId))
      found.code = t(`${KEY}.errors.codeTaken`)
    if (!/^#[0-9a-f]{6}$/i.test(draft.sidebar_color)) found.color = t(`${KEY}.errors.colorInvalid`)
    return found
  })

  // Missing names are pointed out on the first save; a bad code as soon as it is typed.
  const visibleErrors = computed(() => {
    if (attempted.value) return errors.value
    return draft.code && errors.value.code ? { code: errors.value.code } : {}
  })

  const valid = computed(() => Object.keys(errors.value).length === 0)
  const dirty = computed(() => open.value && snapshot(draft) !== baseline.value)

  const diff = computed(() => {
    const before = new Set(basePermissions.value)
    const after = new Set(draft.permissions)
    return {
      added: draft.permissions.filter((code) => !before.has(code)).length,
      removed: basePermissions.value.filter((code) => !after.has(code)).length,
    }
  })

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
      if (mode.value === 'edit') {
        await store.updateRole(role.value.id, draft)
        toast.success(t('pages.rolesManagement.toasts.saved'))
      } else {
        await store.createRole(draft)
        toast.success(t('pages.rolesManagement.toasts.created'))
      }
      open.value = false
    } catch (error) {
      serverError.value = t(roleErrorKey(error))
    } finally {
      saving.value = false
    }
  }

  return reactive({
    open,
    mode,
    role,
    draft,
    readOnly,
    isGuarded,
    lockedCodes,
    codeLocked,
    activeLocked,
    errors: visibleErrors,
    valid,
    dirty,
    diff,
    saving,
    serverError,
    confirmingDiscard,
    openCreate,
    openRole,
    openDuplicate,
    setField,
    setPermissions,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}
