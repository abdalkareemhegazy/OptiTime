/**
 * Organises permission codes the way an administrator thinks about them:
 * areas of the system (domains) → the things in each area (resources) → what
 * a role may do to each thing (actions).
 *
 * A code's last segment is the action and everything before it the resource,
 * so "instructor.schedule.export" is the export action on "instructor.schedule".
 * Codes the backend adds later still appear, under "other", rather than vanish.
 */

const DOMAINS = [
  {
    key: 'administration',
    icon: 'bi bi-shield-lock',
    color: '#5a43f0',
    resources: ['dashboard', 'calendar', 'roles', 'users', 'audit_logs'],
  },
  {
    key: 'system',
    icon: 'bi bi-cpu',
    color: '#0e7490',
    resources: [
      'settings',
      'system',
      'system_backups',
      'imports',
      'integrations',
      'ai.settings',
      'ai.usage',
    ],
  },
  {
    key: 'academic',
    icon: 'bi bi-buildings',
    color: '#0891b2',
    resources: [
      'campuses',
      'buildings',
      'faculties',
      'departments',
      'programs',
      'administrative_units',
      'specializations',
      // The teachers: their profile, and their degrees apart from it.
      'instructors',
      'courses',
      'grading_schemes',
      'study_plans',
      'sections',
      'academic_years',
      'semesters',
      'semester_windows',
      'priority_groups',
      'holidays',
      'rooms',
      // Viewing them is everyone's; uploading, editing and deleting are academic affairs'.
      'regulations',
    ],
  },
  {
    key: 'scheduling',
    icon: 'bi bi-calendar2-week',
    color: '#7c3aed',
    resources: [
      'offerings',
      'schedules',
      'class_sessions',
      'substitutions',
      'teaching_load',
      'schedule',
      'schedule_settings',
      'resources',
      'maintenance_logs',
      'resource_requests',
      'room_reservations',
      'coordinator_rooms',
      'coordinator_courses',
      'coordinator_sections',
      'lecture_requests',
    ],
  },
  {
    // A person's own leave, and their manager's decision on it.
    key: 'staff',
    icon: 'bi bi-airplane',
    color: '#c2410c',
    resources: ['hr', 'hr.leaves'],
  },
  {
    key: 'teaching',
    icon: 'bi bi-person-video3',
    color: '#059669',
    resources: [
      'instructor.profile',
      'instructor.schedule',
      'instructor.requests',
      'instructor.room_reports',
      'instructor.resource_requests',
      'instructor_availability',
    ],
  },
  {
    key: 'students',
    icon: 'bi bi-mortarboard',
    color: '#d97706',
    resources: ['student.schedule', 'student.grades'],
  },
  {
    key: 'exams',
    icon: 'bi bi-journal-check',
    color: '#db2777',
    resources: ['exam_sessions', 'exam_grades', 'assessment_components'],
  },
  { key: 'reports', icon: 'bi bi-graph-up-arrow', color: '#2563eb', resources: ['reports'] },
  {
    key: 'personal',
    icon: 'bi bi-person-gear',
    color: '#64748b',
    resources: ['profile', 'notifications'],
  },
]

const OTHER_DOMAIN = { key: 'other', icon: 'bi bi-three-dots', color: '#94a3b8', resources: [] }

const RESOURCE_ICONS = {
  dashboard: 'bi bi-speedometer2',
  calendar: 'bi bi-calendar3',
  roles: 'bi bi-person-badge',
  users: 'bi bi-people',
  audit_logs: 'bi bi-clock-history',
  system_backups: 'bi bi-cloud-arrow-down',
  settings: 'bi bi-sliders2',
  'ai.settings': 'bi bi-stars',
  'ai.usage': 'bi bi-graph-up-arrow',
  'ai.knowledge': 'bi bi-book-half',
  regulations: 'bi bi-journal-bookmark-fill',
  system: 'bi bi-heart-pulse',
  imports: 'bi bi-file-earmark-arrow-up',
  integrations: 'bi bi-plug',
  campuses: 'bi bi-geo-alt',
  buildings: 'bi bi-building',
  faculties: 'bi bi-bank',
  departments: 'bi bi-diagram-2',
  programs: 'bi bi-mortarboard',
  administrative_units: 'bi bi-diagram-3',
  specializations: 'bi bi-bookmark-star',
  instructors: 'bi bi-person-video3',
  courses: 'bi bi-journal-bookmark',
  grading_schemes: 'bi bi-award',
  study_plans: 'bi bi-journals',
  sections: 'bi bi-collection',
  academic_years: 'bi bi-calendar2-week',
  semesters: 'bi bi-calendar-range',
  semester_windows: 'bi bi-clock-history',
  priority_groups: 'bi bi-sort-numeric-down',
  holidays: 'bi bi-sun',
  rooms: 'bi bi-door-open',
  offerings: 'bi bi-journal-arrow-up',
  schedules: 'bi bi-calendar2-week',
  class_sessions: 'bi bi-calendar2-event',
  substitutions: 'bi bi-person-arms-up',
  teaching_load: 'bi bi-speedometer2',
  hr: 'bi bi-airplane',
  'hr.leaves': 'bi bi-calendar2-x',
  schedule: 'bi bi-stars',
  schedule_settings: 'bi bi-sliders',
  resources: 'bi bi-projector',
  maintenance_logs: 'bi bi-tools',
  resource_requests: 'bi bi-box-seam',
  room_reservations: 'bi bi-calendar2-check',
  coordinator_rooms: 'bi bi-door-closed',
  coordinator_courses: 'bi bi-journal-text',
  coordinator_sections: 'bi bi-grid-3x2-gap',
  lecture_requests: 'bi bi-envelope-paper',
  'instructor.profile': 'bi bi-person-vcard',
  'instructor.schedule': 'bi bi-calendar-week',
  'instructor.requests': 'bi bi-send',
  'instructor.room_reports': 'bi bi-exclamation-diamond',
  'instructor.resource_requests': 'bi bi-box-seam',
  instructor_availability: 'bi bi-calendar2-heart',
  'student.schedule': 'bi bi-calendar3',
  'student.grades': 'bi bi-award',
  exam_sessions: 'bi bi-hourglass-split',
  exam_grades: 'bi bi-clipboard-data',
  assessment_components: 'bi bi-sliders',
  reports: 'bi bi-bar-chart-line',
  profile: 'bi bi-person-circle',
  notifications: 'bi bi-bell',
}

const ACTION_ICONS = {
  view: 'bi bi-eye',
  create: 'bi bi-plus-lg',
  update: 'bi bi-pencil',
  delete: 'bi bi-trash3',
  // Naming who leads a faculty, a department or a unit.
  appoint: 'bi bi-person-badge',
  // Equipment handed over and taken back, and the stock-takes of it.
  lend: 'bi bi-person-check',
  count: 'bi bi-clipboard-check',
  export: 'bi bi-download',
  publish: 'bi bi-send-check',
  submit: 'bi bi-send',
  review: 'bi bi-clipboard-check',
  approve: 'bi bi-patch-check',
  generate: 'bi bi-stars',
  impersonate: 'bi bi-incognito',
  manage: 'bi bi-gear',
  degrees: 'bi bi-mortarboard',
  confirm: 'bi bi-patch-check',
  health: 'bi bi-heart-pulse',
  restore: 'bi bi-arrow-counterclockwise',
  overview: 'bi bi-clipboard-data',
  remind: 'bi bi-bell',
  self: 'bi bi-person',
  approve_team: 'bi bi-patch-check',
}

const ACTION_ORDER = [
  'view',
  'create',
  'update',
  'delete',
  'appoint',
  'lend',
  'count',
  'submit',
  'review',
  'approve',
  'publish',
  'generate',
  'export',
  'impersonate',
  'manage',
  'degrees',
  'confirm',
  'health',
  'restore',
  'overview',
  'remind',
]

/**
 * The permissions the admin role, and whoever is editing, must keep. The
 * backend refuses to remove them; the editor locks them so it never gets there.
 */
export const MANAGEMENT_CODES = ['roles.view', 'roles.update']

function splitCode(code) {
  const at = code.lastIndexOf('.')
  return at < 0
    ? { resource: code, action: 'view' }
    : { resource: code.slice(0, at), action: code.slice(at + 1) }
}

/** Resource and action names as i18n keys (i18n treats dots as nesting). */
export function i18nKey(value) {
  return String(value).replace(/\./g, '_')
}

export function actionIcon(action) {
  return ACTION_ICONS[action] || 'bi bi-bar-chart'
}

function actionRank(action) {
  const at = ACTION_ORDER.indexOf(action)
  return at < 0 ? ACTION_ORDER.length : at
}

/**
 * @param {Array<{ code: string }>} records  the permission catalog from the API
 */
export function buildCatalog(records) {
  const byResource = new Map()
  for (const record of records) {
    const code = String(record?.code || '').trim()
    if (!code) continue
    const { resource, action } = splitCode(code)
    if (!byResource.has(resource)) byResource.set(resource, [])
    // Sensitive permissions ask the holder to confirm who they are before use.
    byResource.get(resource).push({
      code,
      action,
      sensitive: Boolean(record.is_sensitive),
      // Its whole name, which says what it lets one do.
      names: { ar: record.name_ar ?? '', en: record.name_en ?? '' },
    })
  }

  const resources = new Map()
  const makeResource = (key) => {
    const actions = byResource
      .get(key)
      .sort(
        (a, b) => actionRank(a.action) - actionRank(b.action) || a.action.localeCompare(b.action),
      )
    const resource = {
      key,
      i18n: i18nKey(key),
      icon: RESOURCE_ICONS[key] || 'bi bi-puzzle',
      actions,
      codes: actions.map((item) => item.code),
      viewCode: actions.find((item) => item.action === 'view')?.code || '',
    }
    resources.set(key, resource)
    return resource
  }

  const placed = new Set()
  const domains = []
  for (const domain of DOMAINS) {
    const members = domain.resources.filter((key) => byResource.has(key)).map(makeResource)
    members.forEach((resource) => placed.add(resource.key))
    if (members.length) domains.push({ ...domain, resources: members })
  }

  const leftovers = [...byResource.keys()].filter((key) => !placed.has(key)).sort()
  if (leftovers.length) domains.push({ ...OTHER_DOMAIN, resources: leftovers.map(makeResource) })

  for (const domain of domains)
    domain.codes = domain.resources.flatMap((resource) => resource.codes)
  const codes = domains.flatMap((domain) => domain.codes)

  return { domains, resources, codes, total: codes.length }
}

/** How much of the catalog a set of codes covers, overall and per domain. */
export function coverageOf(granted, catalog) {
  let count = 0
  const domains = catalog.domains.map((domain) => {
    const inDomain = domain.codes.filter((code) => granted.has(code)).length
    count += inDomain
    return {
      key: domain.key,
      icon: domain.icon,
      color: domain.color,
      granted: inDomain,
      total: domain.codes.length,
    }
  })
  return {
    granted: count,
    total: catalog.total,
    ratio: catalog.total ? count / catalog.total : 0,
    domains,
  }
}

/** 'full' | 'partial' | 'none' for one resource. */
export function accessLevel(granted, resource) {
  const count = resource.codes.filter((code) => granted.has(code)).length
  if (!count) return 'none'
  return count === resource.codes.length ? 'full' : 'partial'
}

/**
 * The selection after switching one permission. View stays in step with the
 * rest of a resource: granting create, edit or delete also grants view, and
 * removing view removes what depends on it. Locked codes never change.
 */
export function toggleCode(selected, code, on, catalog, locked = new Set()) {
  if (locked.has(code)) return selected
  const next = new Set(selected)
  const resource = catalog.resources.get(splitCode(code).resource)
  if (on) {
    next.add(code)
    if (resource?.viewCode && code !== resource.viewCode) next.add(resource.viewCode)
  } else {
    next.delete(code)
    if (resource && code === resource.viewCode) {
      resource.codes.forEach((item) => locked.has(item) || next.delete(item))
    }
  }
  return next
}

/** Grants or removes many codes at once (a resource, a domain, everything). */
export function setCodes(selected, codes, on, locked = new Set()) {
  const next = new Set(selected)
  for (const code of codes) {
    if (on) next.add(code)
    else if (!locked.has(code)) next.delete(code)
  }
  return next
}
