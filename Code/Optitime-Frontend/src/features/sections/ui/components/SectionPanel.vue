<template>
  <AppSidePanel
    :close-label="t(`${KEY}.panel.close`)"
    :eyebrow="eyebrow"
    icon="bi bi-collection"
    :open="open"
    :title="title"
    tone="emerald"
    @close="$emit('close')"
  >
    <template v-if="section" #chips>
      <span class="re__chip">
        <i :class="COMPONENT_ICONS[section.component]" aria-hidden="true"></i>
        {{ t(`${KEY}.components.${section.component}`) }}
      </span>
      <span class="re__chip">
        <i :class="STATUS_ICONS[section.status]" aria-hidden="true"></i>
        {{ t(`${KEY}.statuses.${section.status}`) }}
      </span>
      <span v-if="section.departmentName" class="re__chip">
        <i class="bi bi-diagram-3" aria-hidden="true"></i>
        {{ section.departmentName }}
      </span>
    </template>

    <template v-if="section" #tools>
      <div class="sp__tabs" role="tablist" :aria-label="t(`${KEY}.panel.tabsLabel`)">
        <button
          v-for="name in TABS"
          :id="`sp-tab-${name}`"
          :key="name"
          type="button"
          role="tab"
          class="sp__tab"
          :class="{ 'is-on': tab === name }"
          :aria-selected="tab === name ? 'true' : 'false'"
          :aria-controls="`sp-pane-${name}`"
          @click="tab = name"
        >
          <i :class="TAB_ICONS[name]" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.tabs.${name}`) }}
          <span
            v-if="(name === 'teachers' && teachersDirty) || (name === 'details' && fieldsDirty)"
            class="sp__dot"
            aria-hidden="true"
          ></span>
        </button>
      </div>
    </template>

    <p v-if="loading" class="sp__wait">
      <i class="bi bi-arrow-repeat sp__spin" aria-hidden="true"></i>
      {{ t(`${KEY}.panel.loading`) }}
    </p>
    <p v-else-if="error" class="sp__error" role="alert">{{ t(error) }}</p>

    <div v-else-if="section" class="sp">
      <!-- Its details -->
      <form
        v-show="tab === 'details'"
        id="sp-pane-details"
        class="sp__pane"
        role="tabpanel"
        aria-labelledby="sp-tab-details"
        novalidate
        @submit.prevent="$emit('save')"
      >
        <fieldset class="sp__fields" :disabled="!canUpdate">
          <div class="sp__row">
            <label class="sp__field sp__field--wide">
              <span class="sp__label">{{ t(`${KEY}.panel.fields.name`) }}</span>
              <input
                class="sp__input"
                :class="{ 'is-bad': formErrors.section_name }"
                :maxlength="LIMITS.name"
                :value="form.section_name"
                @input="$emit('field', 'section_name', $event.target.value)"
              />
              <small v-if="formErrors.section_name" class="sp__bad">
                {{ t(`${KEY}.panel.invalid.${formErrors.section_name}`) }}
              </small>
            </label>
            <label class="sp__field">
              <span class="sp__label">{{ t(`${KEY}.panel.fields.number`) }}</span>
              <input
                class="sp__input"
                :class="{ 'is-bad': formErrors.section_number }"
                dir="ltr"
                :maxlength="LIMITS.number"
                :value="form.section_number"
                @input="$emit('field', 'section_number', $event.target.value)"
              />
              <small v-if="formErrors.section_number" class="sp__bad">
                {{ t(`${KEY}.panel.invalid.${formErrors.section_number}`) }}
              </small>
            </label>
          </div>

          <div class="sp__field">
            <span class="sp__label">{{ t(`${KEY}.panel.fields.component`) }}</span>
            <div class="sp__seg" role="radiogroup" :aria-label="t(`${KEY}.panel.fields.component`)">
              <button
                v-for="kind in COMPONENTS"
                :key="kind"
                type="button"
                role="radio"
                class="sp__seg-btn"
                :class="{ 'is-on': form.component === kind }"
                :aria-checked="form.component === kind ? 'true' : 'false'"
                @click="$emit('field', 'component', kind)"
              >
                <i :class="COMPONENT_ICONS[kind]" aria-hidden="true"></i>
                {{ t(`${KEY}.components.${kind}`) }}
              </button>
            </div>
            <small
              v-if="form.component !== section.component && section.lectures.draft"
              class="sp__hint is-warn"
            >
              {{ t(`${KEY}.panel.componentChange`) }}
            </small>
          </div>

          <div class="sp__row">
            <div class="sp__field">
              <FigureStepper
                :changed="false"
                :disabled="!canUpdate"
                icon="bi bi-people"
                input-id="section-capacity"
                :label="t(`${KEY}.panel.fields.capacity`)"
                :max="LIMITS.capacity"
                :min="1"
                :model-value="form.capacity"
                @update:model-value="$emit('field', 'capacity', $event)"
              />
              <small v-if="formErrors.capacity" class="sp__bad">
                {{ t(`${KEY}.panel.invalid.${formErrors.capacity}`) }}
              </small>
            </div>
            <label v-if="form.component !== 'theory'" class="sp__field">
              <span class="sp__label">{{ t(`${KEY}.panel.fields.parent`) }}</span>
              <select
                class="sp__input"
                :class="{ 'is-bad': formErrors.parent_section_id }"
                :value="form.parent_section_id"
                @change="$emit('field', 'parent_section_id', $event.target.value)"
              >
                <option value="">{{ t(`${KEY}.panel.noParent`) }}</option>
                <option
                  v-for="option in section.theory_sections ?? []"
                  :key="option.id"
                  :value="option.id"
                >
                  {{ option.section_number }} — {{ option.section_name }} ({{
                    t(`${KEY}.course.seats`, { count: option.capacity })
                  }})
                </option>
              </select>
              <small v-if="formErrors.parent_section_id" class="sp__bad">
                {{ t(`${KEY}.panel.invalid.${formErrors.parent_section_id}`) }}
              </small>
              <small class="sp__hint">{{ t(`${KEY}.panel.parentHint`) }}</small>
            </label>
          </div>

          <div class="sp__row">
            <div class="sp__field">
              <span class="sp__label">{{ t(`${KEY}.panel.fields.delivery`) }}</span>
              <div
                class="sp__seg"
                role="radiogroup"
                :aria-label="t(`${KEY}.panel.fields.delivery`)"
              >
                <button
                  v-for="mode in DELIVERY_MODES"
                  :key="mode"
                  type="button"
                  role="radio"
                  class="sp__seg-btn"
                  :class="{ 'is-on': form.delivery_mode === mode }"
                  :aria-checked="form.delivery_mode === mode ? 'true' : 'false'"
                  @click="$emit('field', 'delivery_mode', mode)"
                >
                  <i :class="DELIVERY_ICONS[mode]" aria-hidden="true"></i>
                  {{ t(`${KEY}.delivery.${mode}`) }}
                </button>
              </div>
              <small v-if="form.delivery_mode !== 'in_person'" class="sp__hint">
                {{ t(`${KEY}.panel.deliveryHint`) }}
              </small>
            </div>
            <div class="sp__field">
              <span class="sp__label">{{ t(`${KEY}.panel.fields.language`) }}</span>
              <div
                class="sp__seg"
                role="radiogroup"
                :aria-label="t(`${KEY}.panel.fields.language`)"
              >
                <button
                  v-for="lang in LANGUAGES"
                  :key="lang"
                  type="button"
                  role="radio"
                  class="sp__seg-btn"
                  :class="{ 'is-on': form.language === lang }"
                  :aria-checked="form.language === lang ? 'true' : 'false'"
                  @click="$emit('field', 'language', lang)"
                >
                  {{ t(`${KEY}.languages.${lang}`) }}
                </button>
              </div>
            </div>
          </div>

          <!-- Who may take it -->
          <fieldset class="sp__group">
            <legend class="sp__legend">
              <i class="bi bi-funnel" aria-hidden="true"></i>
              {{ t(`${KEY}.panel.restrictions`) }}
            </legend>
            <p class="sp__hint">{{ t(`${KEY}.panel.restrictionsHint`) }}</p>
            <span class="sp__label">{{ t(`${KEY}.panel.fields.levels`) }}</span>
            <div class="sp__chips">
              <button
                v-for="level in LEVELS"
                :key="level"
                type="button"
                class="sp__chip"
                :class="{ 'is-on': form.levels.includes(level) }"
                :aria-pressed="form.levels.includes(level) ? 'true' : 'false'"
                @click="toggle('levels', level)"
              >
                {{ t(`${KEY}.panel.year`, { year: level }) }}
              </button>
            </div>
            <span class="sp__label">{{ t(`${KEY}.panel.fields.gender`) }}</span>
            <div class="sp__seg" role="radiogroup" :aria-label="t(`${KEY}.panel.fields.gender`)">
              <button
                v-for="value in ['', ...GENDERS]"
                :key="value || 'any'"
                type="button"
                role="radio"
                class="sp__seg-btn"
                :class="{ 'is-on': form.gender === value }"
                :aria-checked="form.gender === value ? 'true' : 'false'"
                @click="$emit('field', 'gender', value)"
              >
                {{ t(`${KEY}.genders.${value || 'any'}`) }}
              </button>
            </div>
            <span class="sp__label">{{ t(`${KEY}.panel.fields.programs`) }}</span>
            <div class="sp__programs">
              <label v-for="program in programs" :key="program.id" class="sp__program">
                <input
                  type="checkbox"
                  :checked="form.programs.includes(program.id)"
                  @change="toggle('programs', program.id)"
                />
                <code dir="ltr">{{ program.code }}</code>
                <span>{{ localName(program) }}</span>
              </label>
            </div>
          </fieldset>

          <!-- How its week is shaped -->
          <fieldset class="sp__group">
            <legend class="sp__legend">
              <i class="bi bi-calendar-week" aria-hidden="true"></i>
              {{ t(`${KEY}.panel.week`) }}
            </legend>
            <p class="sp__hint">
              {{ t(`${KEY}.panel.weekHint`, { minutes: section.weekly_minutes ?? '—' }) }}
            </p>
            <div class="sp__row">
              <label class="sp__field">
                <span class="sp__label">{{ t(`${KEY}.panel.fields.meetings`) }}</span>
                <input
                  class="sp__input"
                  :class="{ 'is-bad': formErrors.meetings_per_week }"
                  type="number"
                  inputmode="numeric"
                  min="1"
                  max="12"
                  :placeholder="t(`${KEY}.panel.auto`)"
                  :value="form.meetings_per_week"
                  @input="$emit('field', 'meetings_per_week', $event.target.value)"
                />
                <small v-if="formErrors.meetings_per_week" class="sp__bad">
                  {{ t(`${KEY}.panel.invalid.${formErrors.meetings_per_week}`) }}
                </small>
              </label>
              <label class="sp__field">
                <span class="sp__label">{{ t(`${KEY}.panel.fields.minutes`) }}</span>
                <input
                  class="sp__input"
                  :class="{ 'is-bad': formErrors.meeting_minutes }"
                  type="number"
                  inputmode="numeric"
                  min="15"
                  max="480"
                  step="5"
                  :placeholder="t(`${KEY}.panel.auto`)"
                  :value="form.meeting_minutes"
                  @input="$emit('field', 'meeting_minutes', $event.target.value)"
                />
                <small v-if="formErrors.meeting_minutes" class="sp__bad">
                  {{ t(`${KEY}.panel.invalid.${formErrors.meeting_minutes}`) }}
                </small>
              </label>
            </div>
          </fieldset>

          <label class="sp__field">
            <span class="sp__label">{{ t(`${KEY}.panel.fields.notes`) }}</span>
            <textarea
              class="sp__input sp__textarea"
              :maxlength="LIMITS.notes"
              rows="3"
              :value="form.notes"
              @input="$emit('field', 'notes', $event.target.value)"
            ></textarea>
          </label>
        </fieldset>

        <div v-if="canUpdate" class="sp__save">
          <AppButton icon="bi bi-check2" :loading="busy === 'save'" type="submit" variant="primary">
            {{ t(`${KEY}.panel.save`) }}
          </AppButton>
        </div>
      </form>

      <!-- Its teachers -->
      <div
        v-show="tab === 'teachers'"
        id="sp-pane-teachers"
        class="sp__pane"
        role="tabpanel"
        aria-labelledby="sp-tab-teachers"
      >
        <p class="sp__intro">
          <i class="bi bi-info-circle" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.teachers.intro`) }}
        </p>
        <ul v-if="teachers.length" class="sp__teachers">
          <li v-for="(teacher, index) in teachers" :key="teacher.instructor_id" class="sp__teacher">
            <div class="sp__teacher-head">
              <strong>{{ localName(teacher) }}</strong>
              <span
                v-if="teacher.qualified !== null && teacher.qualified !== undefined"
                class="sp__badge"
                :class="teacher.qualified ? 'is-ok' : 'is-warn'"
              >
                <i
                  :class="teacher.qualified ? 'bi bi-check2' : 'bi bi-mortarboard'"
                  aria-hidden="true"
                ></i>
                {{ t(`${KEY}.panel.teachers.${teacher.qualified ? 'qualified' : 'notQualified'}`) }}
              </span>
              <small
                class="sp__load"
                :class="{ 'is-warn': teacher.max_hours && teacher.hours > teacher.max_hours }"
              >
                {{
                  t(`${KEY}.panel.teachers.load`, {
                    hours: teacher.hours ?? 0,
                    max: teacher.max_hours ?? '—',
                  })
                }}
              </small>
              <button
                v-if="canUpdate"
                type="button"
                class="sp__remove"
                :aria-label="t(`${KEY}.panel.teachers.remove`, { name: localName(teacher) })"
                @click="$emit('remove-teacher', index)"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
            <div class="sp__teacher-body">
              <div
                class="sp__seg sp__seg--small"
                role="radiogroup"
                :aria-label="t(`${KEY}.panel.teachers.role`)"
              >
                <button
                  v-for="role in ROLES"
                  :key="role"
                  type="button"
                  role="radio"
                  class="sp__seg-btn"
                  :class="{ 'is-on': teacher.role === role }"
                  :aria-checked="teacher.role === role ? 'true' : 'false'"
                  :disabled="!canUpdate"
                  @click="$emit('teacher', index, 'role', role)"
                >
                  <i :class="ROLE_ICONS[role]" aria-hidden="true"></i>
                  {{ t(`${KEY}.roles.${role}`) }}
                </button>
              </div>
              <label class="sp__share">
                <span>{{ t(`${KEY}.panel.teachers.share`) }}</span>
                <input
                  type="range"
                  min="5"
                  max="100"
                  step="5"
                  :disabled="!canUpdate"
                  :value="sharePercent(teacher.load_share)"
                  :aria-valuetext="`${sharePercent(teacher.load_share)}%`"
                  @input="$emit('teacher', index, 'load_share', Number($event.target.value) / 100)"
                />
                <output dir="ltr">{{ sharePercent(teacher.load_share) }}%</output>
              </label>
            </div>
          </li>
        </ul>
        <p v-else class="sp__empty">{{ t(`${KEY}.panel.teachers.none`) }}</p>
        <p v-if="teacherError" class="sp__error" role="alert">{{ teacherError }}</p>

        <div v-if="canUpdate" class="sp__picker">
          <label class="sp__search">
            <i class="bi bi-person-plus" aria-hidden="true"></i>
            <input
              type="search"
              spellcheck="false"
              :aria-label="t(`${KEY}.panel.teachers.search`)"
              :placeholder="t(`${KEY}.panel.teachers.search`)"
              :value="picker.query"
              @focus="!picker.results.length && $emit('picker-query', picker.query)"
              @input="$emit('picker-query', $event.target.value)"
            />
            <i v-if="picker.loading" class="bi bi-arrow-repeat sp__spin" aria-hidden="true"></i>
          </label>
          <ul v-if="options.length" class="sp__options">
            <li v-for="option in options" :key="option.id">
              <span class="sp__option-name">
                <strong>{{ localName(option) }}</strong>
                <small>
                  <template v-if="option.own_department"
                    >{{ t(`${KEY}.panel.teachers.ownDepartment`) }} ·
                  </template>
                  {{
                    t(`${KEY}.panel.teachers.load`, {
                      hours: option.hours ?? 0,
                      max: option.max_hours ?? '—',
                    })
                  }}
                </small>
              </span>
              <span
                v-if="option.qualified !== null && option.qualified !== undefined"
                class="sp__badge"
                :class="option.qualified ? 'is-ok' : 'is-warn'"
              >
                {{ t(`${KEY}.panel.teachers.${option.qualified ? 'qualified' : 'notQualified'}`) }}
              </span>
              <button
                type="button"
                class="sp__add"
                :aria-label="t(`${KEY}.panel.teachers.add`, { name: localName(option) })"
                @click="$emit('add-teacher', option)"
              >
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
              </button>
            </li>
          </ul>
        </div>

        <div v-if="canUpdate" class="sp__save">
          <AppButton
            :disabled="!teachersDirty"
            icon="bi bi-check2"
            :loading="busy === 'teachers'"
            variant="primary"
            @click="$emit('save-teachers')"
          >
            {{ t(`${KEY}.panel.teachers.save`) }}
          </AppButton>
        </div>
      </div>

      <!-- Where it stands -->
      <div
        v-show="tab === 'status'"
        id="sp-pane-status"
        class="sp__pane"
        role="tabpanel"
        aria-labelledby="sp-tab-status"
      >
        <p class="sp__state" :class="`is-${section.status}`">
          <i :class="STATUS_ICONS[section.status]" aria-hidden="true"></i>
          <span>
            <strong>{{ t(`${KEY}.statuses.${section.status}`) }}</strong>
            {{ t(`${KEY}.panel.statusHints.${section.status}`) }}
          </span>
        </p>
        <div v-if="canUpdate && section.status !== 'cancelled'" class="sp__field">
          <span class="sp__label">{{ t(`${KEY}.panel.fields.status`) }}</span>
          <div class="sp__seg" role="radiogroup" :aria-label="t(`${KEY}.panel.fields.status`)">
            <button
              v-for="value in SETTABLE_STATUSES"
              :key="value"
              type="button"
              role="radio"
              class="sp__seg-btn"
              :class="{ 'is-on': section.status === value }"
              :aria-checked="section.status === value ? 'true' : 'false'"
              :disabled="Boolean(busy)"
              @click="section.status !== value && $emit('status', value)"
            >
              <i
                :class="busy === 'status' ? 'bi bi-arrow-repeat sp__spin' : STATUS_ICONS[value]"
                aria-hidden="true"
              ></i>
              {{ t(`${KEY}.statuses.${value}`) }}
            </button>
          </div>
        </div>
        <figure v-if="section.status === 'cancelled' && section.cancelled_reason" class="sp__quote">
          <figcaption>{{ t(`${KEY}.panel.reason`) }}</figcaption>
          <blockquote>{{ section.cancelled_reason }}</blockquote>
        </figure>
        <dl class="sp__facts">
          <div>
            <dt>{{ t(`${KEY}.panel.lectures.draft`) }}</dt>
            <dd>{{ section.lectures.draft }}</dd>
          </div>
          <div>
            <dt>{{ t(`${KEY}.panel.lectures.published`) }}</dt>
            <dd>{{ section.lectures.published }}</dd>
          </div>
          <div>
            <dt>{{ t(`${KEY}.panel.lectures.graded`) }}</dt>
            <dd>{{ section.lectures.graded }}</dd>
          </div>
        </dl>
        <div v-if="canUpdate || canDelete" class="sp__status-actions">
          <AppButton
            v-if="canUpdate && section.status !== 'cancelled'"
            icon="bi bi-slash-circle"
            :loading="busy === 'cancel'"
            :disabled="Boolean(busy)"
            variant="danger"
            @click="$emit('cancel')"
          >
            {{ t(`${KEY}.panel.actions.cancel`) }}
          </AppButton>
          <AppButton
            v-if="canUpdate && section.status === 'cancelled'"
            icon="bi bi-arrow-counterclockwise"
            :loading="busy === 'restore'"
            :disabled="Boolean(busy)"
            @click="$emit('restore')"
          >
            {{ t(`${KEY}.panel.actions.restore`) }}
          </AppButton>
          <AppButton
            v-if="canDelete"
            icon="bi bi-trash3"
            :loading="busy === 'delete'"
            :disabled="Boolean(busy)"
            variant="danger"
            @click="$emit('delete')"
          >
            {{ t(`${KEY}.panel.actions.delete`) }}
          </AppButton>
        </div>
      </div>
    </div>

    <template #foot>
      <div class="sp__foot">
        <AppButton variant="quiet" @click="$emit('close')">
          {{ t(`${KEY}.panel.close`) }}
        </AppButton>
      </div>
    </template>
  </AppSidePanel>
</template>

<script setup>
/**
 * One section of a course in the term: its details (name, number,
 * component, seats, the theory section it is tied to, how and in which
 * language it is taught, who may take it, its week, a note), its teachers
 * with their roles and shares, and where it stands, with cancelling,
 * restoring and deleting.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import FigureStepper from '@/features/offerings/ui/components/FigureStepper.vue'
import {
  COMPONENT_ICONS,
  COMPONENTS,
  DELIVERY_ICONS,
  DELIVERY_MODES,
  GENDERS,
  KEY,
  LANGUAGES,
  LEVELS,
  LIMITS,
  ROLE_ICONS,
  ROLES,
  SETTABLE_STATUSES,
  sharePercent,
  STATUS_ICONS,
} from '@/features/sections/lib/sections'
import { localName } from '@/lib/names'

const TABS = ['details', 'teachers', 'status']

const TAB_ICONS = {
  details: 'bi bi-card-text',
  teachers: 'bi bi-person-video3',
  status: 'bi bi-flag',
}

const props = defineProps({
  open: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  section: { type: Object, default: null },
  term: { type: Object, default: null },
  form: { type: Object, required: true },
  formErrors: { type: Object, default: () => ({}) },
  teachers: { type: Array, default: () => [] },
  teacherError: { type: String, default: '' },
  teachersDirty: { type: Boolean, default: false },
  fieldsDirty: { type: Boolean, default: false },
  picker: { type: Object, required: true },
  canUpdate: { type: Boolean, default: false },
  canDelete: { type: Boolean, default: false },
  /** The action under way: save, teachers, status, cancel, restore or delete. */
  busy: { type: String, default: '' },
})

const emit = defineEmits([
  'close',
  'field',
  'save',
  'teacher',
  'remove-teacher',
  'add-teacher',
  'picker-query',
  'save-teachers',
  'status',
  'cancel',
  'restore',
  'delete',
])

const { t } = useI18n()

const tab = ref('details')

// Each section opens on its details.
watch(
  () => props.section?.id,
  () => {
    tab.value = 'details'
  },
)

const title = computed(() => {
  if (!props.section) return ''
  // «شعبة عملي 1» keeps its last word with the number, so a narrow panel never leaves «1» alone.
  const name = String(props.section.section_name ?? '').replace(/ (\S+)$/, ' $1')
  return [props.section.code, name].filter(Boolean).join(' — ')
})

const eyebrow = computed(() =>
  props.section
    ? t(`${KEY}.panel.eyebrow`, {
        course: props.section.courseName,
        term: localName(props.term),
      })
    : '',
)

/** The programmes: the course's own department's first. */
const programs = computed(() =>
  [...(props.section?.programs ?? [])].sort(
    (a, b) => Number(b.own) - Number(a.own) || String(a.code).localeCompare(String(b.code)),
  ),
)

/** Teachers found, those already on the section left out. */
const options = computed(() =>
  props.picker.results.filter(
    (option) => !props.teachers.some((teacher) => teacher.instructor_id === option.id),
  ),
)

function toggle(field, value) {
  const list = props.form[field] ?? []
  emit(
    'field',
    field,
    list.includes(value) ? list.filter((item) => item !== value) : [...list, value],
  )
}
</script>

<style scoped>
.sp {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.sp__wait,
.sp__error {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.sp__error {
  color: #be123c;
  font-weight: 600;
  font-size: var(--ot-t-xs);
}

.sp__spin {
  animation: ot-spin 900ms linear infinite;
}

/* ---- Tabs ------------------------------------------------------------------------- */

.sp__tabs {
  display: flex;
  gap: 4px;
  padding: 3px;
  border-radius: 12px;
  background: color-mix(in srgb, #fff 70%, transparent);
  overflow-x: auto;
  scrollbar-width: none;
}

.sp__tab {
  position: relative;
  flex: 1 0 auto;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 34px;
  padding: 0 12px;
  border: none;
  border-radius: 9px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #115e59;
  cursor: pointer;
  white-space: nowrap;
}

.sp__tab.is-on {
  background: var(--ot-surface);
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
  color: #0f766e;
}

.sp__tab:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sp__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--ot-amber);
}

/* ---- Fields --------------------------------------------------------------------------- */

.sp__pane {
  display: grid;
  gap: 12px;
}

.sp__fields {
  display: grid;
  gap: 12px;
  margin: 0;
  padding: 0;
  border: none;
  min-width: 0;
}

.sp__row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
  gap: 10px;
}

.sp__field {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.sp__field--wide {
  grid-column: span 1;
}

.sp__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sp__input {
  width: 100%;
  min-width: 0;
  height: 40px;
  padding: 0 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 11px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.sp__textarea {
  height: auto;
  padding: 9px 12px;
  resize: vertical;
}

.sp__input:focus {
  outline: none;
  border-color: #14b8a6;
  box-shadow: var(--ot-ring);
}

.sp__input.is-bad {
  border-color: #e11d48;
}

.sp__bad {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #be123c;
}

.sp__hint {
  margin: 0;
  font-size: var(--ot-t-2xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-faint);
}

.sp__hint.is-warn {
  color: #b45309;
  font-weight: 600;
}

.sp__seg {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  padding: 3px;
  border-radius: 11px;
  background: var(--ot-surface-3);
}

.sp__seg-btn {
  flex: 1 1 auto;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  min-height: 32px;
  padding: 0 10px;
  border: none;
  border-radius: 8px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.sp__seg-btn.is-on {
  background: var(--ot-surface);
  color: #0f766e;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
}

.sp__seg-btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sp__seg-btn:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.sp__seg--small .sp__seg-btn {
  min-height: 28px;
  font-size: var(--ot-t-2xs);
}

.sp__group {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 12px 14px;
  border: 1px solid var(--ot-border);
  border-radius: 13px;
  min-width: 0;
}

.sp__legend {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 0 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.sp__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}

.sp__chip {
  height: 30px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.sp__chip.is-on {
  border-color: color-mix(in srgb, #14b8a6 55%, transparent);
  background: color-mix(in srgb, #14b8a6 11%, var(--ot-surface));
  color: #0f766e;
}

.sp__chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sp__programs {
  display: grid;
  gap: 4px;
  max-height: 180px;
  overflow-y: auto;
}

.sp__program {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 5px 8px;
  border-radius: 8px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
  cursor: pointer;
}

.sp__program:hover {
  background: var(--ot-surface-2);
}

.sp__program code {
  padding: 1px 6px;
  border-radius: 6px;
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.sp__save {
  display: flex;
  justify-content: flex-end;
}

/* ---- Teachers ------------------------------------------------------------------------- */

.sp__intro {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 0;
  padding: 9px 12px;
  border-radius: 10px;
  background: color-mix(in srgb, #14b8a6 8%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: #115e59;
}

.sp__teachers {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.sp__teacher {
  display: grid;
  gap: 8px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface);
}

.sp__teacher-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
}

.sp__teacher-head strong {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.sp__badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.sp__badge.is-ok {
  background: color-mix(in srgb, var(--ot-emerald) 14%, transparent);
  color: #047857;
}

.sp__badge.is-warn {
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #92400e;
}

.sp__load {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

.sp__load.is-warn {
  color: #b45309;
  font-weight: 600;
}

.sp__remove,
.sp__add {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  margin-inline-start: auto;
  border: 1px solid var(--ot-border);
  border-radius: 9px;
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  cursor: pointer;
}

.sp__add {
  color: #0f766e;
  border-color: color-mix(in srgb, #14b8a6 40%, var(--ot-border));
}

.sp__remove:focus-visible,
.sp__add:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sp__teacher-body {
  display: grid;
  gap: 8px;
}

.sp__share {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) 44px;
  align-items: center;
  gap: 10px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sp__share input {
  width: 100%;
  accent-color: #0f766e;
}

.sp__share output {
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.sp__empty {
  margin: 0;
  padding: 14px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: 12px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.sp__picker {
  display: grid;
  gap: 6px;
}

.sp__search {
  display: flex;
  align-items: center;
  gap: 8px;
  height: 40px;
  padding: 0 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 11px;
  background: var(--ot-surface);
  color: var(--ot-text-faint);
}

.sp__search:focus-within {
  border-color: #14b8a6;
  box-shadow: var(--ot-ring);
}

.sp__search input {
  flex: 1;
  min-width: 0;
  height: 100%;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  outline: none;
}

.sp__options {
  display: grid;
  gap: 4px;
  max-height: 260px;
  margin: 0;
  padding: 0;
  overflow-y: auto;
  list-style: none;
}

.sp__options li {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 7px 9px;
  border-radius: 10px;
  background: var(--ot-surface-2);
}

.sp__option-name {
  display: grid;
  min-width: 0;
  flex: 1;
}

.sp__option-name strong {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.sp__option-name small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

/* ---- Status ---------------------------------------------------------------------------- */

.sp__state {
  display: flex;
  align-items: flex-start;
  gap: 9px;
  margin: 0;
  padding: 11px 13px;
  border-radius: 12px;
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.sp__state strong {
  display: block;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.sp__state.is-cancelled {
  background: color-mix(in srgb, var(--ot-danger) 7%, var(--ot-surface));
}

.sp__quote {
  margin: 0;
  padding: 10px 13px;
  border-inline-start: 3px solid #e11d48;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-danger) 5%, var(--ot-surface));
}

.sp__quote figcaption {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #be123c;
}

.sp__quote blockquote {
  margin: 4px 0 0;
  font-size: var(--ot-t-sm);
  white-space: pre-line;
  overflow-wrap: anywhere;
}

.sp__facts {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin: 0;
}

.sp__facts > div {
  display: grid;
  gap: 2px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface-2);
}

.sp__facts dt {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.sp__facts dd {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.sp__status-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.sp__foot {
  display: flex;
  justify-content: flex-end;
}

@media (max-width: 520px) {
  .sp__facts {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .sp__share {
    grid-template-columns: minmax(0, 1fr) 44px;
  }

  .sp__share > span {
    grid-column: 1 / -1;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sp__spin {
    animation: none;
  }
}
</style>
