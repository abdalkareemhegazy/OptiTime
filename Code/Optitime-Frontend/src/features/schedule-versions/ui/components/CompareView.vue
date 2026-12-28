<template>
  <AppSidePanel
    :close-label="t(`${KEY}.actions.close`)"
    :eyebrow="t(`${KEY}.compare.title`)"
    icon="bi bi-layout-split"
    :open="open"
    :title="heading"
    tone="violet"
    @close="$emit('close')"
  >
    <template #tools>
      <div class="cv__tools">
        <button type="button" class="cv__swap" :disabled="loading" @click="$emit('swap')">
          <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
          {{ t(`${KEY}.compare.swap`) }}
        </button>
        <label v-if="result?.courses?.length" class="cv__search">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input
            v-model="query"
            type="search"
            spellcheck="false"
            :aria-label="t(`${KEY}.compare.search`)"
            :placeholder="t(`${KEY}.compare.search`)"
          />
        </label>
      </div>
    </template>

    <div v-if="loading" class="cv__wait" role="status">
      <span class="cv__spinner" aria-hidden="true"></span>
      {{ t(`${KEY}.compare.loading`) }}
    </div>

    <p v-else-if="error" class="cv__error" role="alert">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
      {{ error }}
    </p>

    <template v-else-if="result">
      <dl class="cv__summary">
        <div v-for="key in SUMMARY_KEYS" :key="key" class="cv__stat" :class="`is-${key}`">
          <dt>{{ t(`${KEY}.compare.summary.${key}`) }}</dt>
          <dd><AppCountUp :value="Number(result.summary?.[key]) || 0" /></dd>
        </div>
      </dl>
      <p v-if="result.summary?.changed" class="cv__fields">
        <span v-for="field in CHANGE_FIELDS" :key="field" class="cv__field">
          {{ t(`${KEY}.compare.summary.${field}`) }}
          <b>{{ Number(result.summary?.[field]) || 0 }}</b>
        </span>
      </p>

      <p v-if="!result.courses?.length" class="cv__same">
        <i class="bi bi-check2-circle" aria-hidden="true"></i>
        {{ t(`${KEY}.compare.same`) }}
      </p>
      <p v-else-if="!courses.length" class="cv__same">
        {{ t(`${KEY}.compare.filtered`) }}
      </p>

      <section
        v-for="course in courses"
        :key="course.course?.id || course.course?.code"
        class="cv__course"
      >
        <h3 class="cv__course-title">
          <bdi class="cv__code">{{ course.course?.code }}</bdi>
          {{ localName(course.course) }}
        </h3>
        <div v-for="block in course.sections" :key="block.section?.id" class="cv__section">
          <p class="cv__section-name">
            {{ sectionOf(block.section) }}
          </p>
          <ul class="cv__rows">
            <li
              v-for="(row, index) in block.rows"
              :key="index"
              class="cv__row"
              :class="`is-${row.change}`"
            >
              <p class="cv__change">
                <span class="cv__tag">{{ t(`${KEY}.compare.changes.${row.change}`) }}</span>
                <span v-for="field in row.fields" :key="field" class="cv__what">
                  {{ t(`${KEY}.compare.fields.${field}`) }}
                </span>
              </p>
              <div class="cv__sides">
                <div class="cv__side" :class="{ 'is-empty': !row.before }">
                  <span class="cv__side-name">{{
                    t(`${KEY}.compare.before`, { name: labelA })
                  }}</span>
                  <template v-if="row.before">
                    <span :class="{ 'is-diff': row.fields.includes('time') }">
                      <i class="bi bi-clock" aria-hidden="true"></i>
                      {{ timeOf(row.before) }}
                    </span>
                    <span
                      v-if="row.fields.includes('weeks') || weeksOf(row.before) !== 'every'"
                      :class="{ 'is-diff': row.fields.includes('weeks') }"
                    >
                      <i class="bi bi-calendar2-range" aria-hidden="true"></i>
                      {{
                        t(`pages.coordinatorWeeklySchedule.inspector.weeks.${weeksOf(row.before)}`)
                      }}
                    </span>
                    <span :class="{ 'is-diff': row.fields.includes('room') }">
                      <i class="bi bi-door-open" aria-hidden="true"></i>
                      {{ roomOf(row.before) }}
                    </span>
                    <span :class="{ 'is-diff': row.fields.includes('teacher') }">
                      <i class="bi bi-person-video3" aria-hidden="true"></i>
                      {{ teacherOf(row.before) }}
                    </span>
                  </template>
                  <span v-else>{{ t(`${KEY}.compare.nothing`) }}</span>
                </div>
                <i class="bi bi-arrow-left cv__arrow" aria-hidden="true"></i>
                <div class="cv__side" :class="{ 'is-empty': !row.after }">
                  <span class="cv__side-name">{{
                    t(`${KEY}.compare.after`, { name: labelB })
                  }}</span>
                  <template v-if="row.after">
                    <span :class="{ 'is-diff': row.fields.includes('time') }">
                      <i class="bi bi-clock" aria-hidden="true"></i>
                      {{ timeOf(row.after) }}
                    </span>
                    <span
                      v-if="row.fields.includes('weeks') || weeksOf(row.after) !== 'every'"
                      :class="{ 'is-diff': row.fields.includes('weeks') }"
                    >
                      <i class="bi bi-calendar2-range" aria-hidden="true"></i>
                      {{
                        t(`pages.coordinatorWeeklySchedule.inspector.weeks.${weeksOf(row.after)}`)
                      }}
                    </span>
                    <span :class="{ 'is-diff': row.fields.includes('room') }">
                      <i class="bi bi-door-open" aria-hidden="true"></i>
                      {{ roomOf(row.after) }}
                    </span>
                    <span :class="{ 'is-diff': row.fields.includes('teacher') }">
                      <i class="bi bi-person-video3" aria-hidden="true"></i>
                      {{ teacherOf(row.after) }}
                    </span>
                  </template>
                  <span v-else>{{ t(`${KEY}.compare.nothing`) }}</span>
                </div>
              </div>
            </li>
          </ul>
        </div>
      </section>
    </template>
  </AppSidePanel>
</template>

<script setup>
/**
 * Two versions of a term's timetable, lecture by lecture (Phase 6, step 5):
 * how many stayed as they were, moved in time, room or teacher, or are only
 * in one of them; and course by course, section by section, each change
 * with the two sides next to each other.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import { dayName } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { normalizeWeeks } from '@/features/coordinator-schedule/lib/weekPattern'
import {
  CHANGE_FIELDS,
  KEY,
  SUMMARY_KEYS,
  timeRange,
  versionLabel,
} from '@/features/schedule-versions/lib/versions'
import { localName } from '@/lib/names'

const props = defineProps({
  open: { type: Boolean, default: false },
  /** { a, b, summary, courses } as the server compares them. */
  result: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

defineEmits(['close', 'swap'])

const { t, locale } = useI18n()
const query = ref('')

watch(
  () => props.open,
  (open) => {
    if (open) query.value = ''
  },
)

const labelA = computed(() => versionLabel(props.result?.a))
const labelB = computed(() => versionLabel(props.result?.b))
const heading = computed(() =>
  props.result?.a && props.result?.b
    ? t(`${KEY}.compare.ready`, { a: labelA.value, b: labelB.value })
    : t(`${KEY}.compare.title`),
)

const courses = computed(() => {
  const all = props.result?.courses ?? []
  const needle = query.value.trim().toLowerCase()
  if (!needle) return all
  return all.filter((course) =>
    [course.course?.code, course.course?.name_ar, course.course?.name_en].some((value) =>
      String(value ?? '')
        .toLowerCase()
        .includes(needle),
    ),
  )
})

/** Which weeks a lecture is held in; every week for one compared before weeks existed. */
function weeksOf(lecture) {
  return normalizeWeeks(lecture?.weeks)
}

function timeOf(lecture) {
  return `${dayName(lecture.day, locale.value)} ${timeRange(lecture.start, lecture.end)}`
}

/** A section by its name, which already says «شعبة …»; by its number when it has none. */
function sectionOf(section) {
  const name = String(section?.name ?? '').trim()
  return name || t(`${KEY}.compare.section`, { name: section?.number || '—' })
}

function roomOf(lecture) {
  return lecture.room ? localName(lecture.room) : '—'
}

function teacherOf(lecture) {
  return localName(lecture.teacher) || '—'
}
</script>

<style scoped>
.cv__tools {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.cv__swap {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 34px;
  padding: 0 12px;
  border: none;
  border-radius: 10px;
  background: color-mix(in srgb, #fff 70%, transparent);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #5b21b6;
  cursor: pointer;
}

.cv__swap:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.cv__search {
  display: inline-flex;
  flex: 1 1 180px;
  align-items: center;
  gap: 6px;
  height: 34px;
  padding: 0 10px;
  border-radius: 10px;
  background: color-mix(in srgb, #fff 80%, transparent);
  color: #6d28d9;
}

.cv__search input {
  flex: 1;
  min-width: 0;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
  outline: none;
}

.cv__search:focus-within {
  box-shadow: var(--ot-ring);
}

.cv__wait,
.cv__error,
.cv__same {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0 0 12px;
  padding: 14px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-sm);
}

.cv__wait {
  color: var(--ot-text-muted);
  background: var(--ot-surface-2);
}

.cv__error {
  background: #fff1f2;
  color: #9f1239;
  font-weight: 600;
}

.cv__same {
  background: color-mix(in srgb, var(--ot-emerald) 9%, var(--ot-surface));
  color: #065f46;
  font-weight: 600;
}

.cv__spinner {
  width: 18px;
  height: 18px;
  border: 2px solid color-mix(in srgb, #7c3aed 25%, transparent);
  border-top-color: #7c3aed;
  border-radius: 50%;
  animation: ot-spin 0.8s linear infinite;
}

.cv__summary {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0 0 10px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  overflow: hidden;
  background: var(--ot-border-soft);
}

.cv__stat {
  display: grid;
  gap: 2px;
  padding: 10px 12px;
  background: var(--ot-surface);
}

.cv__stat dt {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.cv__stat dd {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.cv__stat.is-changed dd {
  color: #b45309;
}

.cv__stat.is-added dd {
  color: #047857;
}

.cv__stat.is-removed dd {
  color: #be123c;
}

.cv__fields {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0 0 14px;
}

.cv__field {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 26px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-amber) 12%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #92400e;
}

.cv__course {
  display: grid;
  gap: 8px;
  margin-bottom: 14px;
  padding: 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.cv__course-title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.cv__code {
  padding: 1px 8px;
  border-radius: 7px;
  background: color-mix(in srgb, #7c3aed 10%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  color: #6d28d9;
}

.cv__section {
  display: grid;
  gap: 6px;
}

.cv__section-name {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cv__rows {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.cv__row {
  display: grid;
  gap: 6px;
  padding: 9px 10px;
  border-radius: 10px;
  background: var(--ot-surface-2);
}

.cv__change {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
  margin: 0;
}

.cv__tag,
.cv__what {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.cv__tag {
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #b45309;
}

.cv__row.is-added .cv__tag {
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.cv__row.is-removed .cv__tag {
  background: color-mix(in srgb, #e11d48 13%, transparent);
  color: #be123c;
}

.cv__what {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.cv__sides {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  align-items: stretch;
  gap: 8px;
}

.cv__arrow {
  align-self: center;
  color: var(--ot-text-faint);
}

html[dir='ltr'] .cv__arrow {
  transform: scaleX(-1);
}

.cv__side {
  display: grid;
  align-content: start;
  gap: 3px;
  min-width: 0;
  padding: 7px 9px;
  border-radius: 8px;
  background: var(--ot-surface);
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.cv__side span {
  display: flex;
  align-items: center;
  gap: 5px;
  overflow-wrap: anywhere;
}

.cv__side i {
  color: var(--ot-text-faint);
}

.cv__side .is-diff {
  font-weight: 600;
  color: #92400e;
}

.cv__side.is-empty {
  color: var(--ot-text-faint);
}

.cv__side-name {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

@media (max-width: 480px) {
  .cv__summary {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .cv__sides {
    grid-template-columns: minmax(0, 1fr);
  }

  .cv__arrow {
    justify-self: center;
    transform: rotate(-90deg);
  }

  html[dir='ltr'] .cv__arrow {
    transform: rotate(-90deg);
  }
}

@media (prefers-reduced-motion: reduce) {
  .cv__spinner {
    animation: none;
  }
}
</style>
