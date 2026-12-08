<template>
  <AppShell :page-title="t('routes.importCenter')">
    <div class="ic">
      <SystemHero
        icon="bi bi-file-earmark-arrow-up"
        :stats="heroStats"
        :subtitle="t(`${KEY}.subtitle`)"
        :title="t(`${KEY}.title`)"
        tone="emerald"
      />

      <!-- Where the wizard is -->
      <ol class="rail" :aria-label="t(`${KEY}.stepsLabel`)">
        <li
          v-for="(name, index) in STEPS"
          :key="name"
          class="rail__step"
          :class="{ 'is-current': stepIndex === index, 'is-done': stepIndex > index }"
          :aria-current="stepIndex === index ? 'step' : undefined"
        >
          <span class="rail__dot">
            <i v-if="stepIndex > index" class="bi bi-check-lg" aria-hidden="true"></i>
            <span v-else>{{ index + 1 }}</span>
          </span>
          <span class="rail__label">{{ t(`${KEY}.steps.${name}`) }}</span>
        </li>
      </ol>

      <transition name="step" mode="out-in">
        <!-- 1. What to import -->
        <section v-if="step === 'choose'" key="choose" class="panel">
          <h2 class="panel__title">{{ t(`${KEY}.choose.title`) }}</h2>
          <p class="panel__lead">{{ t(`${KEY}.choose.lead`) }}</p>
          <p v-if="!types.length" class="empty">{{ t(`${KEY}.choose.none`) }}</p>
          <div class="kinds">
            <article
              v-for="(kind, index) in types"
              :key="kind.type"
              class="kind"
              :style="{ '--i': index }"
            >
              <span class="kind__icon" aria-hidden="true"
                ><i :class="IMPORT_ICONS[kind.type]"></i
              ></span>
              <h3 class="kind__name">{{ t(`${KEY}.types.${kind.type}`) }}</h3>
              <p class="kind__meta">
                {{
                  t(`${KEY}.choose.columns`, {
                    n: kind.fields.length,
                    required: kind.fields.filter((f) => f.required).length,
                  })
                }}
              </p>
              <div class="kind__actions">
                <AppActionButton
                  icon="bi bi-arrow-left-right"
                  variant="primary"
                  @click="choose(kind.type)"
                >
                  {{ t(`${KEY}.choose.start`) }}
                </AppActionButton>
                <AppActionButton
                  icon="bi bi-file-earmark-spreadsheet"
                  :loading="busy === `tpl-${kind.type}`"
                  variant="quiet"
                  @click="downloadTemplate(kind.type)"
                >
                  {{ t(`${KEY}.choose.template`) }}
                </AppActionButton>
              </div>
            </article>
          </div>
        </section>

        <!-- 2. The file -->
        <section v-else-if="step === 'upload'" key="upload" class="panel">
          <header class="panel__head">
            <h2 class="panel__title">
              {{ t(`${KEY}.upload.title`, { type: t(`${KEY}.types.${type}`) }) }}
            </h2>
            <AppActionButton icon="bi bi-grid" variant="quiet" @click="reset">{{
              t(`${KEY}.actions.back`)
            }}</AppActionButton>
          </header>
          <label
            class="drop"
            :class="{ 'is-over': dragging, 'is-busy': busy === 'upload' }"
            @dragenter.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @dragover.prevent
            @drop.prevent="onDrop"
          >
            <input accept=".xlsx,.csv" class="drop__input" type="file" @change="onPick" />
            <span class="drop__orb" aria-hidden="true"
              ><i :class="busy === 'upload' ? 'bi bi-hourglass-split' : 'bi bi-cloud-arrow-up'"></i
            ></span>
            <strong>{{
              busy === 'upload' ? t(`${KEY}.upload.reading`) : t(`${KEY}.upload.drop`)
            }}</strong>
            <span class="drop__hint">{{
              t(`${KEY}.upload.hint`, { max: statusStore.settings['files.max_upload_mb'] || 10 })
            }}</span>
          </label>
          <p v-if="uploadError" class="problem" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>{{ uploadError }}
          </p>
          <button type="button" class="linkish" @click="downloadTemplate(type)">
            <i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i
            >{{ t(`${KEY}.choose.template`) }}
          </button>
        </section>

        <!-- 3. Which column is which -->
        <section v-else-if="step === 'map'" key="map" class="panel">
          <header class="panel__head">
            <div>
              <h2 class="panel__title">{{ t(`${KEY}.map.title`) }}</h2>
              <p class="panel__lead">
                {{
                  t(`${KEY}.map.lead`, {
                    file: current?.file?.original_name || '',
                    rows: current?.total_rows || 0,
                  })
                }}
              </p>
            </div>
            <span class="number" dir="ltr">{{ current?.number }}</span>
          </header>

          <div class="mapgrid">
            <div
              v-for="field in fields"
              :key="field.key"
              class="mapfield"
              :class="{ 'is-missing': field.required && mapping[field.key] === null }"
            >
              <label :for="`map-${field.key}`" class="mapfield__label">
                {{ fieldLabel(field.key) }}
                <span v-if="field.required" class="req">{{ t(`${KEY}.map.required`) }}</span>
              </label>
              <span class="mapfield__control">
                <select
                  :id="`map-${field.key}`"
                  :value="mapping[field.key] ?? ''"
                  @change="setColumn(field.key, $event.target.value)"
                >
                  <option value="">{{ t(`${KEY}.map.skip`) }}</option>
                  <option v-for="(header, index) in headers" :key="index" :value="index">
                    {{ header || t(`${KEY}.map.column`, { n: index + 1 }) }}
                  </option>
                </select>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
              </span>
              <span
                v-if="mapping[field.key] !== null && preview[0]"
                class="mapfield__sample"
                :title="t(`${KEY}.map.sample`)"
              >
                {{ preview[0][mapping[field.key]] || '—' }}
              </span>
            </div>
          </div>

          <p v-if="missingRequired.length" class="problem">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            {{ t(`${KEY}.map.missing`, { fields: joinList(missingRequired.map(fieldLabel)) }) }}
          </p>
          <p v-if="duplicateColumns.length" class="problem">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i
            >{{ t(`${KEY}.map.duplicate`) }}
          </p>

          <details v-if="preview.length" class="preview">
            <summary>{{ t(`${KEY}.map.preview`, { n: preview.length }) }}</summary>
            <div class="preview__scroll">
              <table>
                <thead>
                  <tr>
                    <th v-for="(header, index) in headers" :key="index">{{ header }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, r) in preview" :key="r">
                    <td v-for="(cell, c) in row" :key="c">{{ cell }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </details>

          <div class="opts">
            <div v-if="typeInfo?.update_supported" class="opt">
              <span class="opt__label">{{ t(`${KEY}.options.existing`) }}</span>
              <SettingsSegmented
                v-model="options.on_existing"
                :label="t(`${KEY}.options.existing`)"
                :options="[
                  { value: 'skip', label: t(`${KEY}.options.skip`), icon: 'bi bi-skip-forward' },
                  {
                    value: 'update',
                    label: t(`${KEY}.options.update`),
                    icon: 'bi bi-arrow-repeat',
                  },
                ]"
              />
            </div>
            <div class="opt">
              <span class="opt__label">{{ t(`${KEY}.options.mode`) }}</span>
              <SettingsSegmented
                v-model="options.mode"
                :label="t(`${KEY}.options.mode`)"
                :options="[
                  {
                    value: 'valid_only',
                    label: t(`${KEY}.options.validOnly`),
                    icon: 'bi bi-funnel',
                  },
                  {
                    value: 'all_or_nothing',
                    label: t(`${KEY}.options.allOrNothing`),
                    icon: 'bi bi-shield-check',
                  },
                ]"
              />
            </div>
          </div>

          <footer class="panel__foot">
            <AppActionButton variant="quiet" @click="cancel">{{
              t(`${KEY}.actions.cancel`)
            }}</AppActionButton>
            <AppActionButton
              :disabled="missingRequired.length > 0 || duplicateColumns.length > 0"
              icon="bi bi-clipboard-check"
              :loading="busy === 'check'"
              variant="primary"
              @click="check"
            >
              {{ t(`${KEY}.actions.check`) }}
            </AppActionButton>
          </footer>
        </section>

        <!-- 4. What the check found / 5. What happened -->
        <section v-else key="result" class="panel">
          <header class="panel__head">
            <div>
              <h2 class="panel__title">
                {{
                  step === 'done'
                    ? t(`${KEY}.result.doneTitle.${current?.status}`)
                    : t(`${KEY}.result.checkedTitle`)
                }}
              </h2>
              <p class="panel__lead">{{ current?.file?.original_name }}</p>
            </div>
            <span class="number" dir="ltr">{{ current?.number }}</span>
          </header>

          <dl class="tally">
            <div
              v-for="cell in tally"
              :key="cell.key"
              class="tally__cell"
              :class="`tally__cell--${cell.tone}`"
            >
              <dt>{{ cell.label }}</dt>
              <dd><AppCountUp :value="cell.value" /></dd>
            </div>
          </dl>

          <p
            v-if="step === 'checked' && options.mode === 'all_or_nothing' && current?.failed_rows"
            class="problem"
          >
            <i class="bi bi-shield-exclamation" aria-hidden="true"></i
            >{{ t(`${KEY}.result.allOrNothing`) }}
          </p>

          <div v-if="current?.errors?.length" class="errors">
            <div class="errors__head">
              <h3>{{ t(`${KEY}.result.problems`, { n: current.errors_count }) }}</h3>
              <AppActionButton
                icon="bi bi-file-earmark-spreadsheet"
                :loading="busy === 'report'"
                variant="quiet"
                @click="downloadReport"
              >
                {{ t(`${KEY}.result.report`) }}
              </AppActionButton>
            </div>
            <div class="errors__scroll">
              <table>
                <thead>
                  <tr>
                    <th>{{ t(`${KEY}.result.row`) }}</th>
                    <th>{{ t(`${KEY}.result.field`) }}</th>
                    <th>{{ t(`${KEY}.result.problem`) }}</th>
                    <th>{{ t(`${KEY}.result.value`) }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(error, index) in current.errors" :key="index">
                    <td class="num">{{ error.row }}</td>
                    <td>{{ error.column ? fieldLabel(error.column) : '—' }}</td>
                    <td>{{ problemText(error.code) }}</td>
                    <td class="val">{{ error.value }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <footer class="panel__foot">
            <template v-if="step === 'checked'">
              <AppActionButton variant="quiet" @click="step = 'map'">{{
                t(`${KEY}.actions.backToMap`)
              }}</AppActionButton>
              <AppActionButton variant="quiet" @click="cancel">{{
                t(`${KEY}.actions.cancel`)
              }}</AppActionButton>
              <AppActionButton
                :disabled="!current?.valid_rows"
                icon="bi bi-box-arrow-in-down"
                :loading="busy === 'commit'"
                variant="primary"
                @click="commit"
              >
                {{ t(`${KEY}.actions.commit`, { n: current?.valid_rows || 0 }) }}
              </AppActionButton>
            </template>
            <template v-else>
              <RouterLink v-if="destination" class="linkish" :to="{ name: destination }">
                <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i
                >{{ t(`${KEY}.result.open`, { type: t(`${KEY}.types.${type}`) }) }}
              </RouterLink>
              <AppActionButton icon="bi bi-plus-lg" variant="primary" @click="reset">{{
                t(`${KEY}.actions.another`)
              }}</AppActionButton>
            </template>
          </footer>
        </section>
      </transition>

      <!-- Earlier imports -->
      <section v-if="history.length" class="panel">
        <h2 class="panel__title">{{ t(`${KEY}.history.title`) }}</h2>
        <ul class="hist">
          <li v-for="item in history" :key="item.id" class="hist__row">
            <span class="hist__icon" aria-hidden="true"
              ><i :class="IMPORT_ICONS[item.type]"></i
            ></span>
            <div class="hist__main">
              <strong
                >{{ t(`${KEY}.types.${item.type}`) }}
                <span class="number" dir="ltr">{{ item.number }}</span></strong
              >
              <span class="hist__meta">
                {{ item.file?.original_name }} · {{ formatDateTime(item.created_at, locale) }}
                <template v-if="item.creator"> · {{ personName(item.creator) }}</template>
              </span>
            </div>
            <span class="status" :class="`status--${item.status}`">{{
              t(`${KEY}.status.${item.status}`)
            }}</span>
            <span class="hist__counts">
              {{
                t(`${KEY}.history.counts`, {
                  created: item.imported_rows || 0,
                  updated: item.updated_rows || 0,
                  failed: item.failed_rows || 0,
                })
              }}
            </span>
            <AppActionButton
              :loading="busy === `open-${item.id}`"
              variant="quiet"
              @click="reopen(item)"
            >
              {{
                ['uploaded', 'validated'].includes(item.status)
                  ? t(`${KEY}.history.resume`)
                  : t(`${KEY}.history.view`)
              }}
            </AppActionButton>
          </li>
        </ul>
      </section>
    </div>
  </AppShell>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppShell from '@/components/layout/AppShell.vue'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import SettingsSegmented from '@/features/user-settings/ui/components/SettingsSegmented.vue'
import {
  IMPORT_DESTINATIONS,
  IMPORT_ICONS,
  useImportCenter,
} from '@/features/system/model/composables/useImportCenter'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import SystemHero from '@/features/system/ui/components/SystemHero.vue'
import { formatDateTime } from '@/lib/formatBytes'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'system.imports'
const STEPS = ['choose', 'upload', 'map', 'checked', 'done']

const { t, locale } = useI18n()
const authStore = useAuthStore()
const statusStore = useSystemStatusStore()
const {
  types,
  history,
  step,
  type,
  typeInfo,
  fields,
  headers,
  current,
  preview,
  mapping,
  options,
  busy,
  uploadError,
  missingRequired,
  duplicateColumns,
  loadTypes,
  loadHistory,
  choose,
  upload,
  check,
  commit,
  cancel,
  reset,
  reopen,
  downloadTemplate,
  downloadReport,
  fieldLabel,
  problemText,
} = useImportCenter()

const dragging = ref(false)
const stepIndex = computed(() => STEPS.indexOf(step.value))

const destination = computed(() => {
  const name = IMPORT_DESTINATIONS[type.value]
  const permission = {
    students: 'users.view',
    instructors: 'users.view',
    users: 'users.view',
    courses: 'courses.view',
    rooms: 'rooms.view',
  }[type.value]
  return name && permission && authStore.hasPermission(permission) ? name : ''
})

const heroStats = computed(() => {
  const done = history.value.filter((i) => i.status === 'completed')
  return [
    { key: 'kinds', label: t(`${KEY}.stats.kinds`), value: types.value.length, icon: 'bi bi-grid' },
    {
      key: 'imports',
      label: t(`${KEY}.stats.imports`),
      value: done.length,
      icon: 'bi bi-check2-all',
    },
    {
      key: 'rows',
      label: t(`${KEY}.stats.rows`),
      value: done.reduce((sum, i) => sum + (i.imported_rows || 0) + (i.updated_rows || 0), 0),
      icon: 'bi bi-list-check',
    },
    {
      key: 'open',
      label: t(`${KEY}.stats.open`),
      value: history.value.filter((i) => ['uploaded', 'validated'].includes(i.status)).length,
      icon: 'bi bi-hourglass-split',
    },
  ]
})

const tally = computed(() => {
  const c = current.value ?? {}
  const cells = [
    { key: 'total', label: t(`${KEY}.result.total`), value: c.total_rows || 0, tone: 'plain' },
  ]
  if (step.value === 'done') {
    cells.push({
      key: 'created',
      label: t(`${KEY}.result.created`),
      value: c.imported_rows || 0,
      tone: 'good',
    })
    cells.push({
      key: 'updated',
      label: t(`${KEY}.result.updated`),
      value: c.updated_rows || 0,
      tone: 'info',
    })
  } else {
    cells.push({
      key: 'valid',
      label: t(`${KEY}.result.valid`),
      value: c.valid_rows || 0,
      tone: 'good',
    })
  }
  cells.push({
    key: 'skipped',
    label: t(`${KEY}.result.skipped`),
    value: c.skipped_rows || 0,
    tone: 'info',
  })
  cells.push({
    key: 'failed',
    label: t(`${KEY}.result.failed`),
    value: c.failed_rows || 0,
    tone: c.failed_rows ? 'bad' : 'plain',
  })
  return cells
})

function joinList(items) {
  try {
    return new Intl.ListFormat(locale.value === 'en' ? 'en' : 'ar', { type: 'conjunction' }).format(
      items,
    )
  } catch {
    return items.join(', ')
  }
}

function setColumn(field, value) {
  mapping[field] = value === '' ? null : Number(value)
}

function onPick(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  upload(file)
}

function onDrop(event) {
  dragging.value = false
  upload(event.dataTransfer?.files?.[0])
}

function personName(person) {
  return locale.value === 'en'
    ? person.name_en || person.full_name
    : person.full_name || person.name_en
}

onMounted(() => {
  loadTypes()
  loadHistory()
})
</script>

<style scoped>
.ic {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(16px, 1.8vw, 24px);
  padding-bottom: 48px;
}

.rail {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.rail__step {
  position: relative;
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-faint);
  transition:
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
}

.rail__dot {
  display: grid;
  place-items: center;
  flex: none;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  font-size: 0.72rem;
}

.rail__step.is-done {
  color: #047857;
}

.rail__step.is-done .rail__dot {
  background: rgba(52, 211, 153, 0.2);
}

.rail__step.is-current {
  border-color: transparent;
  background: linear-gradient(120deg, #059669, #10b981);
  color: #fff;
  box-shadow: 0 8px 20px rgba(5, 150, 105, 0.28);
}

.rail__step.is-current .rail__dot {
  background: rgba(255, 255, 255, 0.24);
}

.rail__label {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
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
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.panel__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
}

.panel__lead {
  margin: 4px 0 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

.panel__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  padding-top: 14px;
  border-top: 1px solid var(--ot-border-soft);
}

.number {
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.empty {
  margin: 0;
  color: var(--ot-text-muted);
}

.kinds {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
  gap: 14px;
}

.kind {
  display: grid;
  gap: 8px;
  align-content: start;
  padding: 18px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  animation: kind-in 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 70ms);
  transition:
    transform var(--ot-d-base) var(--ot-ease-out),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.kind:hover {
  transform: translateY(-3px);
  box-shadow: var(--ot-shadow-md);
}

@keyframes kind-in {
  from {
    opacity: 0;
    transform: translateY(12px) scale(0.98);
  }
}

.kind__icon {
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border-radius: 14px;
  background: linear-gradient(135deg, #d1fae5, #a7f3d0);
  color: #047857;
  font-size: 20px;
}

.kind__name {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 900;
}

.kind__meta {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.kind__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 4px;
}

.drop {
  position: relative;
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 42px 20px;
  border: 2px dashed color-mix(in srgb, #059669 35%, var(--ot-border));
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, #ecfdf5 60%, var(--ot-surface));
  text-align: center;
  cursor: pointer;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.drop.is-over {
  transform: scale(1.01);
  border-color: #059669;
  background: #d1fae5;
}

.drop.is-busy {
  pointer-events: none;
  opacity: 0.8;
}

.drop__input {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
}

.drop__orb {
  display: grid;
  place-items: center;
  width: 58px;
  height: 58px;
  border-radius: 50%;
  background: linear-gradient(135deg, #34d399, #059669);
  color: #fff;
  font-size: 24px;
  box-shadow: 0 12px 26px rgba(5, 150, 105, 0.3);
  animation: bob 3s var(--ot-ease-in-out, ease-in-out) infinite;
}

@keyframes bob {
  50% {
    transform: translateY(-5px);
  }
}

.drop__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.problem {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 10px 14px;
  border-radius: var(--ot-r-md);
  background: rgba(251, 113, 133, 0.12);
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: #be123c;
}

.linkish {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  justify-self: start;
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-brand-700);
  text-decoration: none;
  cursor: pointer;
}

.mapgrid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 10px 16px;
}

.mapfield {
  display: grid;
  gap: 5px;
  padding: 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.mapfield.is-missing {
  border-color: color-mix(in srgb, #fb7185 45%, var(--ot-border));
}

.mapfield__label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-sm);
  font-weight: 800;
}

.req {
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: rgba(5, 150, 105, 0.12);
  font-size: 0.64rem;
  color: #047857;
}

.mapfield__control {
  position: relative;
  display: block;
}

.mapfield__control select {
  width: 100%;
  padding: 9px 12px;
  padding-inline-end: 32px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-2);
  font: inherit;
  font-size: var(--ot-t-sm);
  appearance: none;
}

.mapfield__control i {
  position: absolute;
  inset-inline-end: 11px;
  top: 50%;
  transform: translateY(-50%);
  pointer-events: none;
  font-size: 12px;
  color: var(--ot-text-faint);
}

.mapfield__sample {
  overflow: hidden;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  white-space: nowrap;
  text-overflow: ellipsis;
}

.preview summary {
  cursor: pointer;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-brand-700);
}

.preview__scroll,
.errors__scroll {
  margin-top: 10px;
  overflow: auto;
  max-height: 360px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
}

table {
  width: 100%;
  border-collapse: collapse;
  font-size: var(--ot-t-xs);
}

th,
td {
  padding: 8px 10px;
  border-bottom: 1px solid var(--ot-border-soft);
  text-align: start;
  white-space: nowrap;
}

th {
  position: sticky;
  top: 0;
  background: var(--ot-surface-3);
  font-weight: 800;
}

td.num {
  font-variant-numeric: tabular-nums;
  font-weight: 800;
}

td.val {
  max-width: 220px;
  overflow: hidden;
  text-overflow: ellipsis;
  color: var(--ot-text-muted);
}

.opts {
  display: flex;
  flex-wrap: wrap;
  gap: 16px 28px;
}

.opt {
  display: grid;
  gap: 6px;
}

.opt__label {
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
}

.tally {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
  gap: 1px;
  margin: 0;
  overflow: hidden;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-border);
}

.tally__cell {
  padding: 12px 16px;
  background: var(--ot-surface);
}

.tally__cell dt {
  font-size: 0.68rem;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  color: var(--ot-text-faint);
}

.tally__cell dd {
  margin: 2px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  font-variant-numeric: tabular-nums;
}

.tally__cell--good dd {
  color: #047857;
}

.tally__cell--info dd {
  color: var(--ot-brand-600);
}

.tally__cell--bad dd {
  color: #be123c;
}

.errors__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.errors__head h3 {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 800;
}

.hist {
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

.hist__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 14px;
  padding: 12px 16px;
  background: var(--ot-surface);
}

.hist__icon {
  display: grid;
  place-items: center;
  width: 36px;
  height: 36px;
  border-radius: 11px;
  background: rgba(16, 185, 129, 0.12);
  color: #047857;
}

.hist__main {
  display: grid;
  gap: 2px;
  flex: 1;
  min-width: 180px;
}

.hist__meta,
.hist__counts {
  font-size: var(--ot-t-xs);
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

.status--completed {
  background: rgba(52, 211, 153, 0.16);
  color: #047857;
}

.status--failed {
  background: rgba(251, 113, 133, 0.16);
  color: #be123c;
}

.status--validated,
.status--uploaded {
  background: rgba(251, 191, 36, 0.18);
  color: #92400e;
}

.step-enter-active,
.step-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.step-enter-from {
  opacity: 0;
  transform: translateY(10px);
}

.step-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

@media (max-width: 860px) {
  .rail {
    grid-template-columns: repeat(5, auto);
    overflow-x: auto;
  }
}

@media (max-width: 720px) {
  .panel {
    padding: 18px 16px;
  }

  .rail__label {
    display: none;
  }

  .rail__step.is-current .rail__label {
    display: inline;
  }
}
</style>
