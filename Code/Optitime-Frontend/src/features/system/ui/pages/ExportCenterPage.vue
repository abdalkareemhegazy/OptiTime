<template>
  <AppShell :page-title="t('routes.exportCenter')">
    <div class="ec">
      <SystemHero
        icon="bi bi-box-arrow-up-right"
        :stats="heroStats"
        :subtitle="t(`${KEY}.subtitle`, { hours: keepHours })"
        :title="t(`${KEY}.title`)"
        tone="amber"
      />

      <!-- A new file -->
      <section class="panel">
        <h2 class="panel__title">{{ t(`${KEY}.new.title`) }}</h2>
        <p v-if="!types.length && !loading" class="empty">{{ t(`${KEY}.new.none`) }}</p>

        <div class="kinds" role="radiogroup" :aria-label="t(`${KEY}.new.title`)">
          <button
            v-for="(kind, index) in types"
            :key="kind.type"
            type="button"
            class="kind"
            :class="{ 'is-on': selected === kind.type }"
            role="radio"
            :aria-checked="selected === kind.type ? 'true' : 'false'"
            :style="{ '--i': index }"
            @click="select(kind.type)"
          >
            <i :class="ICONS[kind.type] || 'bi bi-table'" aria-hidden="true"></i>
            <span>{{ t(`${KEY}.types.${kind.type}`) }}</span>
          </button>
        </div>

        <transition name="fade">
          <div v-if="selectedInfo" class="config">
            <div class="filters">
              <label v-for="filter in visibleFilters" :key="filter" class="pick">
                <span class="pick__label">{{ t(`${KEY}.filters.${filter}`) }}</span>
                <span v-if="FILTER_DATES.includes(filter)" class="pick__control">
                  <input v-model="params[filter]" type="date" />
                </span>
                <span v-else class="pick__control">
                  <select v-model="params[filter]">
                    <option value="">{{ t(`${KEY}.filters.any`) }}</option>
                    <option
                      v-for="option in optionsFor(filter)"
                      :key="option.value"
                      :value="option.value"
                    >
                      {{ option.label }}
                    </option>
                  </select>
                  <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </span>
              </label>
            </div>

            <div class="config__foot">
              <SettingsSegmented
                v-model="format"
                :label="t(`${KEY}.new.format`)"
                :options="[
                  { value: 'xlsx', label: 'Excel', icon: 'bi bi-file-earmark-spreadsheet' },
                  { value: 'csv', label: 'CSV', icon: 'bi bi-filetype-csv' },
                ]"
              />
              <AppActionButton
                icon="bi bi-lightning-charge"
                :loading="creating"
                variant="primary"
                @click="create"
              >
                {{ t(`${KEY}.new.action`) }}
              </AppActionButton>
            </div>
          </div>
        </transition>
      </section>

      <!-- The files made -->
      <section class="panel">
        <header class="panel__head">
          <h2 class="panel__title">{{ t(`${KEY}.list.title`) }}</h2>
          <AppActionButton
            icon="bi bi-arrow-clockwise"
            :loading="loading"
            variant="quiet"
            @click="load"
          >
            {{ t(`${KEY}.list.refresh`) }}
          </AppActionButton>
        </header>
        <p v-if="!files.length && !loading" class="empty">{{ t(`${KEY}.list.empty`) }}</p>
        <ul v-else class="list">
          <li
            v-for="(item, index) in files"
            :key="item.id"
            class="ex-line"
            :class="`ex-line--${item.status}`"
            :style="{ '--i': index }"
          >
            <span class="ex-line__icon" aria-hidden="true">
              <i
                :class="
                  item.format === 'csv' ? 'bi bi-filetype-csv' : 'bi bi-file-earmark-spreadsheet'
                "
              ></i>
            </span>
            <div class="ex-line__main">
              <strong>
                {{ t(`${KEY}.types.${item.type}`) }}
                <span class="number" dir="ltr">{{ item.number }}</span>
              </strong>
              <span class="ex-line__meta">
                {{ formatDateTime(item.created_at, locale) }}
                <template v-if="item.rows_count !== null">
                  · {{ t(`${KEY}.list.rows`, { n: item.rows_count }) }}</template
                >
                <template v-if="filterSummary(item)"> · {{ filterSummary(item) }}</template>
              </span>
            </div>
            <span class="status" :class="`status--${item.status}`">
              {{
                item.status === 'ready' && item.expires_at
                  ? t(`${KEY}.list.expires`, { at: relativeTime(item.expires_at, locale) })
                  : t(`${KEY}.status.${item.status}`)
              }}
            </span>
            <div class="ex-line__actions">
              <AppActionButton
                v-if="item.downloadable"
                icon="bi bi-download"
                :loading="busy === item.id"
                variant="quiet"
                @click="download(item)"
              >
                {{ t(`${KEY}.list.download`) }}
              </AppActionButton>
              <AppIconButton
                icon="bi bi-trash3"
                :title="t(`${KEY}.list.delete`)"
                variant="danger"
                @click="remove(item)"
              />
            </div>
          </li>
        </ul>
      </section>
    </div>
  </AppShell>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppShell from '@/components/layout/AppShell.vue'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppIconButton from '@/components/common/AppIconButton.vue'
import SettingsSegmented from '@/features/user-settings/ui/components/SettingsSegmented.vue'
import { systemService } from '@/features/system/api/system.service'
import { exportsService } from '@/features/system/api/transfers.service'
import SystemHero from '@/features/system/ui/components/SystemHero.vue'
import { describeApiError } from '@/lib/apiErrors'
import { formatDateTime } from '@/lib/formatBytes'
import { relativeTime } from '@/lib/relativeTime'

const KEY = 'system.exports'
const FILTER_DATES = ['from', 'to']
/** Filters this screen offers; the server accepts a few more (by person, by event). */
const OFFERED = [
  'department_id',
  'faculty_id',
  'status',
  'study_status',
  'year_level',
  'role_id',
  'specialization_id',
  'type',
  'from',
  'to',
]

const ICONS = {
  users: 'bi bi-people',
  students: 'bi bi-mortarboard',
  instructors: 'bi bi-person-video3',
  courses: 'bi bi-journal-bookmark',
  rooms: 'bi bi-door-open',
  audit_logs: 'bi bi-journal-text',
}

const { t, locale } = useI18n()
const toast = useToast()

const types = ref([])
const files = ref([])
const lookups = ref({})
const loading = ref(false)
const creating = ref(false)
const busy = ref('')
const selected = ref('')
const format = ref('xlsx')
const params = reactive({})
const keepHours = computed(() => lookups.value.settings?.['exports.keep_hours'] ?? 24)

const selectedInfo = computed(() => types.value.find((k) => k.type === selected.value) ?? null)
const visibleFilters = computed(() =>
  (selectedInfo.value?.filters ?? []).filter((f) => OFFERED.includes(f)),
)

const heroStats = computed(() => [
  {
    key: 'lists',
    label: t(`${KEY}.stats.lists`),
    value: types.value.length,
    icon: 'bi bi-list-ul',
  },
  { key: 'files', label: t(`${KEY}.stats.files`), value: files.value.length, icon: 'bi bi-files' },
  {
    key: 'ready',
    label: t(`${KEY}.stats.ready`),
    value: files.value.filter((f) => f.downloadable).length,
    icon: 'bi bi-check2-circle',
  },
  {
    key: 'rows',
    label: t(`${KEY}.stats.rows`),
    value: files.value.reduce((sum, f) => sum + (f.rows_count || 0), 0),
    icon: 'bi bi-table',
  },
])

function name(item) {
  if (!item) return ''
  return locale.value === 'en'
    ? item.name_en || item.name_ar || item.name
    : item.name_ar || item.name_en || item.name
}

function optionsFor(filter) {
  const l = lookups.value
  switch (filter) {
    case 'department_id':
      return (l.departments ?? []).map((d) => ({ value: d.id, label: name(d) }))
    case 'faculty_id':
      return (l.faculties ?? []).map((f) => ({ value: f.id, label: name(f) }))
    case 'role_id':
      return (l.roles ?? []).map((r) => ({ value: r.id, label: name(r) }))
    case 'specialization_id':
      return (l.specializations ?? []).map((s) => ({ value: s.id, label: name(s) }))
    case 'year_level':
      return Array.from({ length: 7 }, (_, i) => ({ value: String(i + 1), label: String(i + 1) }))
    case 'status':
      return (
        selected.value === 'rooms'
          ? ['available', 'maintenance', 'unavailable']
          : ['active', 'inactive', 'locked', 'suspended']
      ).map((v) => ({
        value: v,
        label: t(`${KEY}.values.${selected.value === 'rooms' ? 'room_status' : 'status'}.${v}`),
      }))
    case 'study_status':
      return ['regular', 'suspended', 'graduated'].map((v) => ({
        value: v,
        label: t(`${KEY}.values.study_status.${v}`),
      }))
    case 'type':
      return ['class', 'lab', 'hall'].map((v) => ({
        value: v,
        label: t(`${KEY}.values.room_type.${v}`),
      }))
    default:
      return []
  }
}

function filterSummary(item) {
  const entries = Object.entries(item.params ?? {}).filter(([, v]) => v)
  return entries.length ? t(`${KEY}.list.filtered`, { n: entries.length }) : ''
}

function select(type) {
  selected.value = type
  for (const key of Object.keys(params)) delete params[key]
}

async function load() {
  loading.value = true
  try {
    const [kinds, list] = await Promise.all([exportsService.getTypes(), exportsService.list()])
    types.value = kinds
    files.value = list
  } catch (error) {
    toast.error(describeApiError(error))
  } finally {
    loading.value = false
  }
}

async function create() {
  if (!selected.value) return
  creating.value = true
  try {
    const clean = Object.fromEntries(
      Object.entries(params).filter(([, v]) => v !== '' && v !== null),
    )
    const item = await exportsService.create(selected.value, format.value, clean)
    files.value = [item, ...files.value]
    toast.success(t(`${KEY}.toasts.ready`, { n: item.rows_count ?? 0 }))
    download(item)
  } catch (error) {
    toast.error(describeApiError(error))
  } finally {
    creating.value = false
  }
}

async function download(item) {
  busy.value = item.id
  try {
    const { url } = await exportsService.link(item.id)
    // A signed link that works for a few minutes; the browser downloads it.
    window.location.assign(url)
  } catch (error) {
    toast.error(describeApiError(error))
    load()
  } finally {
    busy.value = ''
  }
}

async function remove(item) {
  try {
    await exportsService.remove(item.id)
    files.value = files.value.filter((f) => f.id !== item.id)
  } catch (error) {
    toast.error(describeApiError(error))
  }
}

onMounted(async () => {
  load()
  try {
    lookups.value = await systemService.getLookups()
  } catch {
    // Filters then offer no choices; exporting everything still works.
  }
})
</script>

<style scoped>
.ec {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(16px, 1.8vw, 24px);
  padding-bottom: 48px;
}

.panel {
  display: grid;
  gap: 16px;
  padding: 22px 24px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-xl);
  background: var(--ot-glass-strong);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  box-shadow: var(--ot-shadow-sm);
}

.panel__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.panel__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
}

.empty {
  margin: 0;
  color: var(--ot-text-muted);
  font-weight: 700;
}

.kinds {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: 10px;
}

.kind {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 16px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
  cursor: pointer;
  animation: kind-in 480ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 50ms);
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

@keyframes kind-in {
  from {
    opacity: 0;
    transform: translateY(10px);
  }
}

.kind i {
  font-size: 22px;
  color: #b45309;
}

.kind:hover {
  transform: translateY(-2px);
}

.kind.is-on {
  border-color: transparent;
  background: linear-gradient(135deg, #fef3c7, #fde68a);
  box-shadow:
    0 0 0 2px #f59e0b,
    0 10px 24px rgba(217, 119, 6, 0.2);
}

.config {
  display: grid;
  gap: 14px;
  padding-top: 14px;
  border-top: 1px solid var(--ot-border-soft);
}

.filters {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
  gap: 10px 14px;
}

.pick {
  display: grid;
  gap: 5px;
}

.pick__label {
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
}

.pick__control {
  position: relative;
  display: block;
}

.pick__control select,
.pick__control input {
  width: 100%;
  padding: 9px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-2);
  font: inherit;
  font-size: var(--ot-t-sm);
  appearance: none;
}

.pick__control select {
  padding-inline-end: 32px;
}

.pick__control i {
  position: absolute;
  inset-inline-end: 11px;
  top: 50%;
  transform: translateY(-50%);
  pointer-events: none;
  font-size: 12px;
  color: var(--ot-text-faint);
}

.config__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.list {
  display: grid;
  gap: 1px;
  margin: 0;
  padding: 0;
  overflow: hidden;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-border);
  list-style: none;
}

.ex-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 14px;
  padding: 12px 16px;
  background: var(--ot-surface);
  animation: kind-in 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 40ms);
}

.ex-line--expired {
  opacity: 0.65;
}

.ex-line__icon {
  display: grid;
  place-items: center;
  width: 38px;
  height: 38px;
  border-radius: 11px;
  background: rgba(251, 191, 36, 0.16);
  color: #b45309;
  font-size: 18px;
}

.ex-line__main {
  display: grid;
  gap: 2px;
  flex: 1;
  min-width: 200px;
}

.ex-line__meta {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.ex-line__actions {
  display: flex;
  align-items: center;
  gap: 6px;
}

.number {
  margin-inline-start: 6px;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.68rem;
  color: var(--ot-text-muted);
}

.status {
  padding: 2px 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.7rem;
  font-weight: 800;
  color: var(--ot-text-muted);
}

.status--ready {
  background: rgba(52, 211, 153, 0.16);
  color: #047857;
}

.status--failed {
  background: rgba(251, 113, 133, 0.16);
  color: #be123c;
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

@media (max-width: 720px) {
  .panel {
    padding: 18px 16px;
  }
}
</style>
