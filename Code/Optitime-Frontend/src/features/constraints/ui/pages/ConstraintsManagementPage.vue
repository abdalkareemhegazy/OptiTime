<template>
  <div class="cs">
    <!-- Hero -->
    <header class="ch">
      <div class="ch__cover" aria-hidden="true">
        <span class="ch__orb ch__orb--a"></span>
        <span class="ch__orb ch__orb--b"></span>
        <span class="ch__mesh"></span>
      </div>

      <div class="ch__body">
        <!-- Three rules on a tilted plane, in three dimensions -->
        <div class="ch__rig" aria-hidden="true">
          <div class="ch__rig-inner">
            <span class="ch__bar ch__bar--a"></span>
            <span class="ch__bar ch__bar--b"></span>
            <span class="ch__bar ch__bar--c"></span>
            <span class="ch__plate"></span>
          </div>
        </div>

        <div class="ch__text">
          <h1 class="ch__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="ch__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>

        <div class="ch__actions">
          <AppButton
            v-if="can.update.value"
            icon="bi bi-arrow-counterclockwise"
            variant="ghost"
            @click="restoreDefaults"
          >
            {{ t(`${KEY}.actions.restoreDefaults`) }}
          </AppButton>
        </div>
      </div>

      <dl class="ch__stats">
        <div
          v-for="(stat, index) in statCells"
          :key="stat.key"
          class="stat"
          :style="{ '--s': index }"
        >
          <dt class="stat__label">
            <i :class="stat.icon" aria-hidden="true"></i>
            {{ stat.label }}
          </dt>
          <dd
            class="stat__value"
            :class="[
              { 'stat__value--brand': index === 0 },
              stat.tone ? `stat__value--${stat.tone}` : '',
            ]"
          >
            <AppCountUp :delay="index * 80" :value="stat.value" />
            <small v-if="stat.note">{{ stat.note }}</small>
          </dd>
        </div>
      </dl>
    </header>

    <transition name="swap" mode="out-in">
      <section v-if="!can.view.value" key="forbidden" class="cempty">
        <span class="cempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
        <h2 class="cempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
        <p class="cempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
      </section>

      <div v-else-if="!initialized && loading" key="loading" class="skel-stack" aria-busy="true">
        <div v-for="n in 3" :key="n" class="skel" :style="{ '--i': n }"></div>
      </div>

      <section v-else-if="loadError && !draft" key="error" class="cempty">
        <span class="cempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
        <h2 class="cempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
        <p class="cempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
        <AppButton icon="bi bi-arrow-clockwise" :loading="loading" @click="refresh">
          {{ t(`${KEY}.actions.retry`) }}
        </AppButton>
      </section>

      <div v-else-if="draft" key="form" class="panels">
        <!-- Does the week hold what has been planned into it -->
        <div v-if="capacityKnown" class="capacity" :class="{ 'is-short': capacity.short }">
          <i
            :class="capacity.short ? 'bi bi-exclamation-triangle-fill' : 'bi bi-check2-circle'"
            aria-hidden="true"
          ></i>
          <span class="capacity__text">
            <strong>{{ t(`${KEY}.capacity.title`, { placements: capacity.hours }) }}</strong>
            <span>
              {{ t(`${KEY}.capacity.needed`, { count: capacity.needed }) }}
              {{
                capacity.short
                  ? t(`${KEY}.capacity.short`, {
                      count: Math.round(capacity.needed - capacity.hours),
                    })
                  : t(`${KEY}.capacity.ok`)
              }}
            </span>
          </span>
        </div>

        <!-- The teaching day -->
        <section class="panel">
          <header class="panel__head">
            <h2 class="panel__title">{{ t(`${KEY}.sections.day`) }}</h2>
            <p class="panel__hint">{{ t(`${KEY}.sections.dayHint`) }}</p>
          </header>

          <div class="grid">
            <div v-for="field in DAY_FIELDS" :key="field.name" class="field">
              <label class="field__label" :for="`${uid}-${field.name}`">{{
                t(`${KEY}.fields.${field.label}`)
              }}</label>
              <SettingsInput
                :disabled="!can.update.value"
                :icon="field.icon"
                :input-id="`${uid}-${field.name}`"
                :invalid="Boolean(errorFor(field.name))"
                :model-value="String(draft[field.name] ?? '')"
                :type="field.type"
                @update:model-value="setField(field.name, $event)"
              />
              <p v-if="errorFor(field.name)" class="field__error">{{ errorFor(field.name) }}</p>
              <p v-else class="field__hint">{{ t(`${KEY}.fieldHints.${field.label}`) }}</p>
            </div>

            <!-- The times a lecture may begin at. Its length is its own, so
                 this is a choice of three rather than a number to type. -->
            <div class="field">
              <span class="field__label">{{ t(`${KEY}.fields.stepMinutes`) }}</span>
              <div class="steps" role="group" :aria-label="t(`${KEY}.fields.stepMinutes`)">
                <button
                  v-for="choice in STEP_CHOICES"
                  :key="choice"
                  type="button"
                  class="steps__pick"
                  :class="{ 'is-on': Number(draft.step_minutes) === choice }"
                  :aria-pressed="Number(draft.step_minutes) === choice ? 'true' : 'false'"
                  :disabled="!can.update.value"
                  @click="setField('step_minutes', String(choice))"
                >
                  {{ t(`${KEY}.fields.stepValue`, { count: choice }) }}
                </button>
              </div>
              <p v-if="errorFor('step_minutes')" class="field__error">
                {{ errorFor('step_minutes') }}
              </p>
              <p v-else class="field__hint">{{ t(`${KEY}.fieldHints.stepMinutes`) }}</p>
            </div>
          </div>

          <WeekPreview :gap-minutes="Number(draft.gap_minutes) || 0" :shape="shape" />
        </section>

        <DayShapePanel
          :bounds="dayShape.bounds.value"
          :disabled="!can.update.value"
          :issues="dayShape.issues.value"
          :kinds="dayShape.kinds.value"
          :load-error="dayShape.loadError.value"
          :max-per-day="dayShape.maxPerDay.value"
          :slots="dayShape.slots.value"
          :study-days="dayShape.studyDays.value"
          @add="dayShape.add"
          @remove="dayShape.remove"
          @update="dayShape.update"
        />

        <!-- Study days -->
        <section class="panel">
          <header class="panel__head">
            <h2 class="panel__title">{{ t(`${KEY}.sections.days`) }}</h2>
            <p class="panel__hint">{{ t(`${KEY}.sections.daysHint`) }}</p>
          </header>

          <div class="days" role="group" :aria-label="t(`${KEY}.sections.days`)">
            <button
              v-for="day in draft.study_days"
              :key="day.value"
              type="button"
              class="day"
              :class="{ 'is-on': day.enabled }"
              :aria-pressed="day.enabled ? 'true' : 'false'"
              :disabled="!can.update.value"
              @click="toggleDay(day.value)"
            >
              {{ t(`${KEY}.dayNames.${day.value}`) }}
            </button>
          </div>
          <p v-if="errorFor('study_days')" class="field__error">{{ errorFor('study_days') }}</p>
        </section>

        <!-- Breaks -->
        <section class="panel">
          <header class="panel__head">
            <h2 class="panel__title">{{ t(`${KEY}.sections.breaks`) }}</h2>
            <p class="panel__hint">{{ t(`${KEY}.sections.breaksHint`) }}</p>
          </header>

          <ul v-if="draft.break_times.length" class="breaks">
            <li v-for="(item, index) in draft.break_times" :key="item.key" class="brk">
              <div class="brk__times">
                <SettingsInput
                  :disabled="!can.update.value"
                  icon="bi bi-hourglass-top"
                  :input-id="`${uid}-${item.key}-start`"
                  :invalid="Boolean(breakError(item.key, index))"
                  :model-value="item.start"
                  type="time"
                  @update:model-value="setBreak(item.key, 'start', $event)"
                />
                <span class="brk__dash" aria-hidden="true">—</span>
                <SettingsInput
                  :disabled="!can.update.value"
                  icon="bi bi-hourglass-bottom"
                  :input-id="`${uid}-${item.key}-end`"
                  :invalid="Boolean(breakError(item.key, index))"
                  :model-value="item.end"
                  type="time"
                  @update:model-value="setBreak(item.key, 'end', $event)"
                />
              </div>

              <div class="brk__controls">
                <button
                  type="button"
                  class="sw"
                  :class="{ 'is-on': item.enabled }"
                  role="switch"
                  :aria-checked="item.enabled ? 'true' : 'false'"
                  :aria-label="t(`${KEY}.breaks.enabled`)"
                  :disabled="!can.update.value"
                  @click="setBreak(item.key, 'enabled', !item.enabled)"
                >
                  <span class="sw__track" aria-hidden="true"><span class="sw__thumb"></span></span>
                </button>
                <button
                  v-if="can.update.value"
                  type="button"
                  class="brk__remove"
                  :aria-label="t(`${KEY}.breaks.remove`)"
                  :title="t(`${KEY}.breaks.remove`)"
                  @click="removeBreak(item.key)"
                >
                  <i class="bi bi-trash3" aria-hidden="true"></i>
                </button>
              </div>

              <p v-if="breakError(item.key, index)" class="brk__error">
                {{ breakError(item.key, index) }}
              </p>
            </li>
          </ul>
          <p v-else class="panel__empty">{{ t(`${KEY}.breaks.none`) }}</p>

          <button v-if="can.update.value" type="button" class="addbtn" @click="addBreak">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            {{ t(`${KEY}.breaks.add`) }}
          </button>
        </section>

        <!-- Hard rules -->
        <section class="panel">
          <header class="panel__head">
            <h2 class="panel__title">
              {{ t(`${KEY}.sections.hard`) }}
              <span class="panel__count">{{ counts.hard }}/{{ HARD_RULES.length }}</span>
            </h2>
            <p class="panel__hint">{{ t(`${KEY}.sections.hardHint`) }}</p>
          </header>

          <ul class="rules">
            <RuleRow
              v-for="rule in HARD_RULES"
              :key="rule.key"
              :disabled="!can.update.value"
              kind="hard"
              :rule="rule"
              :state="hardState(rule.key)"
              @toggle="toggleHard(rule.key)"
            />
          </ul>
        </section>

        <!-- Soft rules -->
        <section class="panel">
          <header class="panel__head">
            <h2 class="panel__title">
              {{ t(`${KEY}.sections.soft`) }}
              <span class="panel__count">{{ counts.soft }}/{{ SOFT_RULES.length }}</span>
            </h2>
            <p class="panel__hint">{{ t(`${KEY}.sections.softHint`) }}</p>
          </header>

          <ul class="rules">
            <RuleRow
              v-for="rule in SOFT_RULES"
              :key="rule.key"
              :disabled="!can.update.value"
              kind="soft"
              :rule="rule"
              :state="softState(rule.key)"
              @toggle="toggleSoft(rule.key)"
              @weight="setWeight(rule.key, $event)"
            />
          </ul>

          <!-- The lowest quality a version is submitted with (Phase 6, step 8); none when empty. -->
          <div class="minimum">
            <span class="minimum__icon" aria-hidden="true"><i class="bi bi-speedometer2"></i></span>
            <div class="field minimum__field">
              <label class="field__label" :for="`${uid}-quality_minimum`">{{
                t(`${KEY}.fields.qualityMinimum`)
              }}</label>
              <SettingsInput
                :disabled="!can.update.value"
                :input-id="`${uid}-quality_minimum`"
                :invalid="Boolean(errorFor('quality_minimum'))"
                :model-value="String(draft.quality_minimum ?? '')"
                :placeholder="t(`${KEY}.fields.qualityMinimumNone`)"
                type="number"
                @update:model-value="setField('quality_minimum', $event)"
              />
              <p v-if="errorFor('quality_minimum')" class="field__error">
                {{ errorFor('quality_minimum') }}
              </p>
              <p v-else class="field__hint">{{ t(`${KEY}.fieldHints.qualityMinimum`) }}</p>
            </div>
          </div>
        </section>

        <!-- Rules that belong to one thing -->
        <section class="panel">
          <header class="panel__head">
            <h2 class="panel__title">
              {{ t(`${KEY}.scoped.title`) }}
              <span class="panel__count">{{ scoped.rules.value.length }}</span>
            </h2>
            <p class="panel__hint">{{ t(`${KEY}.scoped.hint`) }}</p>
          </header>

          <p v-if="scoped.loadError.value" class="scoped__note is-bad">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            {{ scoped.loadError.value }}
          </p>

          <p v-else-if="!scoped.rules.value.length" class="scoped__note">
            <i class="bi bi-sliders" aria-hidden="true"></i>
            {{ t(`${KEY}.scoped.empty`) }}
          </p>

          <ul v-else class="scoped__list">
            <ScopedRuleRow
              v-for="rule in scoped.rules.value"
              :key="rule.key"
              :catalogue="scoped.catalogue.value"
              :disabled="!can.update.value"
              :issue="scoped.issues.value[rule.key] || scoped.fieldErrors.value[rule.key] || ''"
              :rule="rule"
              :things="thingsFor(rule.scope_type)"
              @remove="scoped.remove(rule.key)"
              @update="scoped.update(rule.key, $event)"
              @value="scoped.setValue(rule.key, $event)"
            />
          </ul>

          <button v-if="can.update.value" type="button" class="addbtn" @click="scoped.add()">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            {{ t(`${KEY}.scoped.add`) }}
          </button>
        </section>
      </div>
    </transition>
  </div>

  <!-- Unsaved changes -->
  <transition name="bar">
    <div v-if="dirty && can.update.value" class="savebar">
      <span class="savebar__text">
        <strong>{{ t(`${KEY}.unsaved.title`) }}</strong>
        <span>{{ serverError || t(`${KEY}.unsaved.text`) }}</span>
      </span>
      <div class="savebar__actions">
        <AppButton :disabled="saving" variant="quiet" @click="resetToSaved">
          {{ t(`${KEY}.actions.reset`) }}
        </AppButton>
        <AppButton icon="bi bi-check2" :loading="saving" variant="primary" @click="save">
          {{ saving ? t(`${KEY}.actions.saving`) : t(`${KEY}.actions.save`) }}
        </AppButton>
      </div>
    </div>
  </transition>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import { HARD_RULES, LIMITS, SOFT_RULES } from '@/features/constraints/lib/constraintCatalogue'
import { useConstraintsManagementPage } from '@/features/constraints/model/composables/useConstraintsManagementPage'
import { useCoursesStore } from '@/features/courses/model/stores/courses.store'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useRoomsStore } from '@/features/rooms/model/stores/rooms.store'
import { useOptionGroups } from '@/lib/useOptionGroups'
import DayShapePanel from '@/features/constraints/ui/components/DayShapePanel.vue'
import RuleRow from '@/features/constraints/ui/components/RuleRow.vue'
import ScopedRuleRow from '@/features/constraints/ui/components/ScopedRuleRow.vue'
import WeekPreview from '@/features/constraints/ui/components/WeekPreview.vue'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import { localName } from '@/lib/names'

const KEY = 'pages.constraintsManagement'
const uid = `cs-${Math.random().toString(36).slice(2, 8)}`

const DAY_FIELDS = [
  { name: 'day_start', label: 'dayStart', icon: 'bi bi-sunrise', type: 'time' },
  { name: 'day_end', label: 'dayEnd', icon: 'bi bi-sunset', type: 'time' },
  { name: 'gap_minutes', label: 'gapMinutes', icon: 'bi bi-distribute-horizontal', type: 'number' },
  { name: 'max_daily_lectures', label: 'maxDaily', icon: 'bi bi-speedometer2', type: 'number' },
  { name: 'capacity_threshold', label: 'capacityThreshold', icon: 'bi bi-percent', type: 'number' },
]

/** How far apart the start times sit. Anything finer only crowds the board. */
const STEP_CHOICES = LIMITS.stepMinutes.values

const { t, locale } = useI18n()
const { collegeOf, departmentName } = useOptionGroups()

const organizationStore = useOrganizationStore()
const roomsStore = useRoomsStore()
const coursesStore = useCoursesStore()
const instructorsStore = useInstructorsStore()

const {
  draft,
  initialized,
  loading,
  loadError,
  saving,
  refresh,
  dirty,
  issues,
  breakProblems,
  serverFields,
  serverBreaks,
  serverError,
  shape,
  capacity,
  capacityKnown,
  counts,
  can,
  setField,
  toggleHard,
  toggleSoft,
  setWeight,
  toggleDay,
  setBreak,
  addBreak,
  removeBreak,
  resetToSaved,
  restoreDefaults,
  save,
  scoped,
  dayShape,
} = useConstraintsManagementPage()

/**
 * The things a scoped rule can be about, by kind.
 *
 * Read from the stores the page already has, so choosing a room or a course
 * offers exactly what the rest of the app shows — and a kind whose list this
 * role may not read simply offers nothing rather than an empty box with no
 * explanation.
 */
const thingLists = computed(() => ({
  faculty: organizationStore.faculties.map((row) => ({
    id: row.id,
    label: localName(row),
  })),
  // Each with the heading it falls under in the list.
  department: organizationStore.departments.map((row) => ({
    id: row.id,
    label: localName(row),
    heading: collegeOf(row.id),
  })),
  room: roomsStore.rooms.map((row) => ({
    id: row.id,
    label: localName(row),
    heading: localName(row.building),
  })),
  course: coursesStore.courses.map((row) => ({
    id: row.id,
    label: `${row.code} — ${localName(row)}`,
    heading: departmentName(row.department_id),
  })),
  instructor: instructorsStore.instructors.map((row) => ({
    id: row.id,
    label: row.name || row.email || row.id,
    heading: departmentName(row.department_id),
  })),
}))

function thingsFor(scopeType) {
  return [...(thingLists.value[scopeType] ?? [])].sort((a, b) =>
    `${a.label}`.localeCompare(`${b.label}`, locale.value),
  )
}

const statCells = computed(() => [
  {
    key: 'places',
    icon: 'bi bi-hourglass-split',
    label: t(`${KEY}.stats.places`),
    value: shape.value.teachingHoursPerWeek,
    note: t(`${KEY}.stats.placesNote`, { count: shape.value.teachingHoursPerDay }),
  },
  {
    key: 'days',
    icon: 'bi bi-calendar-week',
    label: t(`${KEY}.stats.days`),
    value: shape.value.dayCount,
    note: t(`${KEY}.stats.daysNote`, { count: shape.value.blockedStarts }),
  },
  {
    key: 'hard',
    icon: 'bi bi-shield-check',
    label: t(`${KEY}.stats.hard`),
    value: counts.value.hard,
    note: t(`${KEY}.stats.hardNote`, { count: HARD_RULES.length }),
  },
  {
    key: 'soft',
    icon: 'bi bi-sliders',
    label: t(`${KEY}.stats.soft`),
    value: counts.value.soft,
    note: t(`${KEY}.stats.softNote`, { count: SOFT_RULES.length }),
    tone: counts.value.onDefault ? 'warn' : '',
  },
])

function hardState(key) {
  return (
    draft.value.hard_constraints.find((rule) => rule.key === key) ?? {
      enabled: false,
      stored: true,
    }
  )
}

function softState(key) {
  return (
    draft.value.soft_constraints.find((rule) => rule.key === key) ?? {
      enabled: false,
      weight: 1,
      stored: true,
    }
  )
}

/** What the server said about a field, else what this page can already see. */
function errorFor(field) {
  if (serverFields.value[field]) return serverFields.value[field]
  const code = issues.value[field]
  return code && code !== 'breakProblem' ? t(`${KEY}.errors.${code}`) : ''
}

function breakError(key, index) {
  if (serverBreaks.value[index]) return serverBreaks.value[index]
  const code = breakProblems.value[key]
  return code ? t(`${KEY}.breaks.issues.${code}`) : ''
}
</script>

<style scoped>
.cs {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  /* Room for the fixed save bar, so the last rule never sits under it. */
  padding-bottom: 88px;
}

@media (max-width: 560px) {
  /* The bar wraps onto two rows at this width and stands taller. */
  .cs {
    padding-bottom: 148px;
  }
}

/* ---- Hero ------------------------------------------------------------------------------- */

.ch {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #eef2ff, #e0e7ff 58%, #c7d2fe);
  box-shadow: var(--ot-shadow-sm);
}

.ch__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.ch__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.ch__orb--a {
  inset-block-start: -110px;
  inset-inline-end: -60px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(79, 70, 229, 0.24), transparent 70%);
  animation: ot-drift 13s var(--ot-ease-in-out) infinite;
}

.ch__orb--b {
  inset-block-end: -140px;
  inset-inline-start: 12%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(14, 165, 233, 0.16), transparent 70%);
  animation: ot-drift 17s var(--ot-ease-in-out) infinite reverse;
}

.ch__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #4338ca 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #4338ca 8%, transparent) 1px, transparent 1px);
  background-size: 30px 30px;
  mask-image: radial-gradient(circle at 85% 6%, #000, transparent 70%);
}

.ch__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- Three rules standing on a tilted plane ------------------------------------------- */

.ch__rig {
  flex: none;
  width: 96px;
  height: 86px;
  perspective: 620px;
}

.ch__rig-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(54deg) rotateZ(-36deg);
  animation: rig-in 900ms var(--ot-ease-out) backwards;
}

@keyframes rig-in {
  from {
    opacity: 0;
    transform: rotateX(54deg) rotateZ(-36deg) translateZ(-40px);
  }
}

.ch__plate {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 72px;
  height: 72px;
  border-radius: 14px;
  background: linear-gradient(135deg, #c7d2fe, #818cf8);
  box-shadow: 0 16px 28px rgba(67, 56, 202, 0.28);
}

.ch__bar {
  position: absolute;
  inset-block-end: 50%;
  inset-inline-start: 50%;
  width: 13px;
  border-radius: 4px 4px 2px 2px;
  transform-origin: bottom center;
}

.ch__bar--a {
  height: 34px;
  background: linear-gradient(180deg, #34d399, #059669);
  transform: translateZ(6px) translateX(-26px) rotateX(-90deg);
  animation: bar-pulse 5s var(--ot-ease-in-out) infinite;
}

.ch__bar--b {
  height: 50px;
  background: linear-gradient(180deg, #818cf8, #4338ca);
  transform: translateZ(6px) translateX(-6px) rotateX(-90deg);
  animation: bar-pulse 5s var(--ot-ease-in-out) 0.6s infinite;
}

.ch__bar--c {
  height: 26px;
  background: linear-gradient(180deg, #fbbf24, #d97706);
  transform: translateZ(6px) translateX(14px) rotateX(-90deg);
  animation: bar-pulse 5s var(--ot-ease-in-out) 1.2s infinite;
}

@keyframes bar-pulse {
  50% {
    filter: brightness(1.15);
  }
}

.ch__text {
  flex: 1;
  min-width: 0;
}

.ch__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 700;
  color: #1e1b4b;
  letter-spacing: var(--ot-track-tight);
}

.ch__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #3730a3;
  line-height: var(--ot-lh-base);
}

.ch__actions {
  flex: none;
}

/* ---- Stats ------------------------------------------------------------------------------ */

.ch__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #4338ca 14%, transparent);
  background: color-mix(in srgb, #4338ca 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #eef2ff 78%, transparent);
  animation: ot-settle 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 70ms + 120ms);
}

.stat__label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  text-transform: uppercase;
  color: #4338ca;
}

.stat__label i {
  font-size: 11px;
}

.stat__value {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: #1e1b4b;
  font-variant-numeric: tabular-nums;
}

.stat__value--brand {
  color: #4338ca;
}

.stat__value--warn {
  color: #92400e;
}

.stat__value small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #4338ca;
  opacity: 0.85;
}

@media (max-width: 900px) {
  .ch__body {
    flex-wrap: wrap;
  }

  .ch__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .ch__body {
    padding: 18px;
  }

  .ch__rig {
    display: none;
  }

  .ch__actions {
    width: 100%;
  }

  .stat {
    padding: 11px 14px;
  }
}

/* ---- Capacity ------------------------------------------------------------------------------ */

.capacity {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 18px;
  border: 1px solid color-mix(in srgb, var(--ot-emerald) 28%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-emerald) 7%, var(--ot-surface));
  color: #047857;
}

.capacity.is-short {
  border-color: color-mix(in srgb, var(--ot-danger) 30%, transparent);
  background: color-mix(in srgb, var(--ot-danger) 7%, var(--ot-surface));
  color: #be123c;
}

.capacity > i {
  flex: none;
  font-size: 17px;
}

.capacity__text {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.capacity__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.capacity__text span {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

/* ---- Panels ---------------------------------------------------------------------------------- */

.panels {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.panel {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  padding: 18px 20px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.panel__head {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
}

.panel__title {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.panel__count {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

.panel__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.panel__empty {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 14px;
}

@media (max-width: 760px) {
  .grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 480px) {
  .grid {
    grid-template-columns: minmax(0, 1fr);
  }
}

.field {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
  min-width: 0;
}

.field__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.field__hint {
  margin: 0;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  line-height: var(--ot-lh-snug);
}

/* Rules that belong to one thing: each is its own card, because each has its
   own shape — hours, a window, a set of days. */
.scoped__list {
  display: grid;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.scoped__note {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin: 0;
  padding: 1.1rem;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-md, 16px);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-sm);
  text-align: center;
}

.scoped__note.is-bad {
  border-style: solid;
  border-color: color-mix(in srgb, var(--ot-danger, #b91c1c) 35%, var(--ot-border));
  color: var(--ot-danger, #b91c1c);
}

/* Three choices, side by side: the grid step is a decision, not a measurement. */
.steps {
  display: flex;
  gap: 4px;
  padding: 4px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md, 16px);
  background: var(--ot-surface-2);
}

.steps__pick {
  flex: 1;
  padding: 0.44rem 0.2rem;
  border: 1px solid transparent;
  border-radius: calc(var(--ot-r-md, 16px) - 5px);
  background: transparent;
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.steps__pick:hover:not(:disabled) {
  background: var(--ot-surface);
  color: var(--ot-text);
}

.steps__pick.is-on {
  border-color: var(--ot-brand-300);
  background: var(--ot-surface);
  color: var(--ot-brand-700);
  box-shadow: var(--ot-shadow-sm);
  transform: translateY(-1px);
}

.steps__pick:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

@media (prefers-reduced-motion: reduce) {
  .steps__pick {
    transition: none;
  }

  .steps__pick.is-on {
    transform: none;
  }
}

.field__error {
  margin: 0;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #be123c;
}

/* The minimum quality to submit with, under the soft rules it is measured by. */
.minimum {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  margin-top: 14px;
  padding: 14px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
}

.minimum__icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 38px;
  height: 38px;
  border-radius: 12px;
  background: var(--ot-brand-50);
  color: var(--ot-brand-600);
  font-size: var(--ot-t-md);
}

.minimum__field {
  flex: 1;
  max-width: 360px;
}

/* ---- Study days -------------------------------------------------------------------------------- */

.days {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.day {
  min-width: 68px;
  height: 38px;
  padding: 0 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.day:hover:not(:disabled) {
  border-color: color-mix(in srgb, #4f46e5 45%, var(--ot-border));
  transform: translateY(-1px);
}

.day.is-on {
  border-color: transparent;
  background: #4338ca;
  color: #fff;
}

.day:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.day:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Breaks -------------------------------------------------------------------------------------- */

.breaks {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0;
  margin: 0;
  padding: 0;
  list-style: none;
}

.brk {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  padding: 12px 0;
  border-top: 1px solid var(--ot-border-soft);
}

.brk:first-child {
  border-top: none;
}

.brk__times {
  flex: 1;
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: min(260px, 100%);
}

.brk__dash {
  flex: none;
  color: var(--ot-text-faint);
}

.brk__controls {
  flex: none;
  display: flex;
  align-items: center;
  gap: 8px;
}

.brk__remove {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border: none;
  border-radius: 8px;
  background: transparent;
  color: var(--ot-text-faint);
  font-size: 12px;
  cursor: pointer;
}

.brk__remove:hover {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.brk__remove:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.brk__error {
  flex-basis: 100%;
  margin: 0;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #be123c;
}

.sw {
  flex: none;
  display: inline-flex;
  align-items: center;
  padding: 0;
  border: none;
  background: none;
  cursor: pointer;
}

.sw:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.sw__track {
  position: relative;
  width: 40px;
  height: 22px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.sw.is-on .sw__track {
  background: var(--ot-emerald);
}

.sw__thumb {
  position: absolute;
  inset-block-start: 3px;
  inset-inline-start: 3px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: #fff;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.3);
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.sw.is-on .sw__thumb {
  transform: translateX(18px);
}

html[dir='rtl'] .sw.is-on .sw__thumb {
  transform: translateX(-18px);
}

.sw:focus-visible .sw__track {
  box-shadow: var(--ot-ring);
}

.addbtn {
  justify-self: start;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 34px;
  padding: 0 14px;
  border: 1px dashed color-mix(in srgb, #4f46e5 45%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: transparent;
  color: #4338ca;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
}

.addbtn:hover {
  background: color-mix(in srgb, #4f46e5 7%, transparent);
}

.addbtn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.rules {
  margin: 0;
  padding: 0;
  list-style: none;
}

/* ---- Unsaved changes ------------------------------------------------------------------------------- */

.savebar {
  position: fixed;
  inset-block-end: 16px;
  inset-inline: 24px;
  z-index: 900;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  max-width: 720px;
  margin: 0 auto;
  padding: 12px 18px;
  border: 1px solid color-mix(in srgb, #4f46e5 26%, transparent);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
}

.savebar__text {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.savebar__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.savebar__text span {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.savebar__actions {
  flex: none;
  display: flex;
  align-items: center;
  gap: 8px;
}

@media (max-width: 560px) {
  .savebar {
    inset-inline: 12px;
    border-radius: var(--ot-r-lg);
  }
}

.bar-enter-active,
.bar-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.bar-enter-from,
.bar-leave-to {
  opacity: 0;
  transform: translateY(14px);
}

/* ---- Loading, empty, error ---------------------------------------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.skel {
  height: 132px;
  border-radius: var(--ot-r-xl);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 25%,
    color-mix(in srgb, var(--ot-surface-3) 55%, #fff) 37%,
    var(--ot-surface-3) 63%
  );
  background-size: 400% 100%;
  animation: ot-sweep 1.5s var(--ot-ease-in-out) infinite;
}

.cempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.cempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.cempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.cempty__text {
  margin: 0 0 6px;
  max-width: 46ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-base);
}

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease);
}

.swap-enter-from,
.swap-leave-to {
  opacity: 0;
  transform: translateY(6px);
}

@media (prefers-reduced-motion: reduce) {
  .ch__orb,
  .ch__rig-inner,
  .ch__bar,
  .skel {
    animation: none;
  }
}
</style>
