<template>
  <section
    v-if="facultyRow || departmentRow"
    class="bc"
    :aria-label="t(`${KEY}.label`)"
    :title="t(`${KEY}.hint`)"
  >
    <!-- The colleges of the week: one to read on its own, or all of them. -->
    <div v-if="facultyRow" class="bc__row" role="group" :aria-label="t(`${KEY}.label`)">
      <span class="bc__name">
        <i class="bi bi-buildings" aria-hidden="true"></i>
        {{ t(`${KEY}.label`) }}
      </span>
      <div class="bc__chips">
        <button
          type="button"
          class="bc__chip"
          :class="{ 'is-on': !faculty }"
          :aria-pressed="!faculty ? 'true' : 'false'"
          @click="pickFaculty('')"
        >
          <span>{{ t(`${KEY}.all`) }}</span>
          <small>{{ total }}</small>
        </button>
        <button
          v-for="college in colleges"
          :key="college.id"
          type="button"
          class="bc__chip"
          :class="{ 'is-on': faculty === college.id }"
          :aria-pressed="faculty === college.id ? 'true' : 'false'"
          @click="pickFaculty(college.id)"
        >
          <span>{{ college.label }}</span>
          <small>{{ college.count }}</small>
          <b v-if="college.conflicts" class="bc__clash" :title="t(`${KEY}.conflicts`)">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i
            >{{ college.conflicts }}
          </b>
        </button>
      </div>
    </div>

    <!-- The departments of the college read, when it has more than one. -->
    <div v-if="departmentRow" class="bc__row" role="group" :aria-label="t(`${KEY}.department`)">
      <span class="bc__name">
        <i class="bi bi-diagram-3" aria-hidden="true"></i>
        {{ t(`${KEY}.department`) }}
      </span>
      <div class="bc__chips">
        <button
          type="button"
          class="bc__chip is-sub"
          :class="{ 'is-on': !department }"
          :aria-pressed="!department ? 'true' : 'false'"
          @click="$emit('update:department', '')"
        >
          <span>{{ t(`${KEY}.allDepartments`) }}</span>
          <small>{{ departmentsTotal }}</small>
        </button>
        <button
          v-for="part in departments"
          :key="part.id"
          type="button"
          class="bc__chip is-sub"
          :class="{ 'is-on': department === part.id }"
          :aria-pressed="department === part.id ? 'true' : 'false'"
          @click="$emit('update:department', part.id)"
        >
          <span>{{ part.label }}</span>
          <small>{{ part.count }}</small>
          <b v-if="part.conflicts" class="bc__clash" :title="t(`${KEY}.conflicts`)">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>{{ part.conflicts }}
          </b>
        </button>
      </div>
    </div>
  </section>
</template>

<script setup>
/**
 * A week of the whole institution, read one college at a time — or one
 * department of it. It narrows what the board shows (its lectures, figures,
 * problems and exports), never what is generated or saved: the scope above
 * the generator decides that. A week generated for every college can so be
 * looked at college by college without being thrown away.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.timetableStudio.colleges'

const props = defineProps({
  /** [{ id, label, count, conflicts, departments: [{ id, label, count, conflicts }] }] */
  colleges: { type: Array, default: () => [] },
  /** Lectures in the whole week, every college. */
  total: { type: Number, default: 0 },
  /** The college read ('' for all of them). */
  faculty: { type: String, default: '' },
  /** The department read ('' for all of the college's). */
  department: { type: String, default: '' },
})

const emit = defineEmits(['update:faculty', 'update:department'])

const { t } = useI18n()

/** The colleges are offered when the week has more than one. */
const facultyRow = computed(() => props.colleges.length > 1)

/** The college whose departments are offered: the one read, or the week's only one. */
const readCollege = computed(() =>
  props.faculty
    ? (props.colleges.find((item) => item.id === props.faculty) ?? null)
    : props.colleges.length === 1
      ? props.colleges[0]
      : null,
)
const departments = computed(() => readCollege.value?.departments ?? [])
const departmentRow = computed(() => departments.value.length > 1)
const departmentsTotal = computed(() =>
  departments.value.reduce((sum, part) => sum + part.count, 0),
)

function pickFaculty(id) {
  if (id === props.faculty) return
  emit('update:faculty', id)
  emit('update:department', '')
}
</script>

<style scoped>
.bc {
  display: grid;
  gap: 8px;
  min-width: 0;
  padding: 8px 10px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-surface) 92%, transparent);
  box-shadow: var(--ot-shadow-sm);
}

.bc__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
  min-width: 0;
}

.bc__name {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 6px;
  min-width: 76px;
  font-size: 0.74rem;
  font-weight: 600;
  color: var(--ot-text-muted);
}

.bc__name i {
  color: var(--ot-brand-500);
}

.bc__chips {
  display: flex;
  flex: 1 1 240px;
  flex-wrap: wrap;
  gap: 6px;
  min-width: 0;
}

.bc__chip {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  min-width: 0;
  max-width: 100%;
  min-height: 34px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--ot-text-soft);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.bc__chip span {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.bc__chip small {
  flex: none;
  min-width: 22px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.66rem;
  text-align: center;
  font-variant-numeric: tabular-nums;
}

.bc__chip:hover {
  border-color: var(--ot-brand-300);
  color: var(--ot-text);
}

.bc__chip.is-on {
  border-color: transparent;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet, #8b5cf6));
  color: #fff;
  box-shadow: 0 6px 16px -10px color-mix(in srgb, var(--ot-brand-500) 90%, transparent);
}

.bc__chip.is-on small {
  background: rgba(255, 255, 255, 0.22);
  color: #fff;
}

.bc__chip.is-sub.is-on {
  background: color-mix(in srgb, var(--ot-brand-500) 12%, var(--ot-surface));
  border-color: color-mix(in srgb, var(--ot-brand-500) 40%, var(--ot-border));
  color: var(--ot-brand-700, #4a32cf);
  box-shadow: none;
}

.bc__chip.is-sub.is-on small {
  background: color-mix(in srgb, var(--ot-brand-500) 16%, var(--ot-surface));
  color: inherit;
}

.bc__chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.bc__clash {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 3px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: #fff1f2;
  color: #be123c;
  font-size: 0.64rem;
  font-weight: 600;
}

@media (max-width: 760px) {
  .bc__name {
    flex: 1 1 100%;
  }

  .bc__chips {
    flex-basis: 100%;
  }
}

@media (prefers-reduced-motion: reduce) {
  .bc__chip {
    transition: none;
  }
}
</style>
