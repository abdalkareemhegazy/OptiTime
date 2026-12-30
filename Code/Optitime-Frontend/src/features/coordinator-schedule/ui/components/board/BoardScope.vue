<template>
  <section class="sc" :aria-label="t(`${KEY}.label`)">
    <div class="sc__kinds" role="tablist" :aria-label="t(`${KEY}.label`)">
      <button
        v-for="item in kindList"
        :key="item.kind"
        type="button"
        role="tab"
        class="sc__kind"
        :class="{ 'is-on': kind === item.kind }"
        :aria-selected="kind === item.kind ? 'true' : 'false'"
        :disabled="item.kind !== 'all' && !item.count"
        @click="pickKind(item.kind)"
      >
        <i :class="ICONS[item.kind]" aria-hidden="true"></i>
        <span class="sc__kind-name">{{ t(`${KEY}.kinds.${item.kind}`) }}</span>
        <small>{{ item.count }}</small>
      </button>
    </div>

    <div v-if="kind !== 'all'" class="sc__picker">
      <button
        type="button"
        class="sc__step"
        :disabled="position <= 0"
        :aria-label="t(`${KEY}.prev`)"
        :title="t(`${KEY}.prev`)"
        @click="step(-1)"
      >
        <i class="bi bi-chevron-right" aria-hidden="true"></i>
      </button>
      <div class="sc__pickbox">
        <label class="sc__field">
          <i :class="ICONS[kind]" class="sc__icon" aria-hidden="true"></i>
          <select
            ref="selectEl"
            class="sc__select"
            :value="current ? focus : ''"
            :aria-label="t(`${KEY}.choose.${kind}`)"
            @change="emit('update:focus', $event.target.value)"
          >
            <option v-if="!current" value="" disabled>{{ t(`${KEY}.pick`) }}</option>
            <GroupedOptions :groups="sections" />
          </select>
          <i class="bi bi-chevron-down sc__chev" aria-hidden="true"></i>
        </label>
        <p v-if="current" class="sc__about">
          <span>{{ current.sub }}</span>
          <span v-if="current.conflicts" class="sc__clash">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i
            >{{ current.conflicts }}
          </span>
        </p>
      </div>
      <button
        type="button"
        class="sc__step"
        :disabled="position < 0 || position >= ordered.length - 1"
        :aria-label="t(`${KEY}.next`)"
        :title="t(`${KEY}.next`)"
        @click="step(1)"
      >
        <i class="bi bi-chevron-left" aria-hidden="true"></i>
      </button>
    </div>
    <p v-else class="sc__all">
      <i class="bi bi-info-circle" aria-hidden="true"></i>
      <span>{{
        total > CROWDED
          ? t(countKey(`${KEY}.allCrowded`, total), { count: total })
          : t(countKey(`${KEY}.allNote`, total, { zero: true }), { count: total })
      }}</span>
    </p>
  </section>
</template>

<script setup>
/**
 * Whose timetable the board shows: the whole week, a year of a department
 * (its students' week), a teacher or a room. A week of three thousand
 * lectures cannot be read at once — a day of it drew six hundred lectures on
 * top of each other — so the choice is made here, in plain view, and stepped
 * through one after another with the arrows. The one shown is chosen from the
 * browser's own list, grouped as the institution is: a year under its
 * college, a teacher under their department, a room under its building; what
 * it holds (its lectures and hours, a teacher's load, a room's use, its
 * clashes) is said beside it.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { openSelectMenu } from '@/app/plugins/selectMenus'
import { countKey } from '@/lib/countKey'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { useOptionGroups } from '@/lib/useOptionGroups'

const KEY = 'pages.timetableStudio.scope'
const ICONS = {
  all: 'bi bi-grid-3x3-gap',
  cohorts: 'bi bi-mortarboard',
  teachers: 'bi bi-person-video3',
  rooms: 'bi bi-door-open',
}
const PREFIX = { c: 'cohorts', t: 'teachers', r: 'rooms' }
/** More lectures than this, and the whole week is said to be crowded. */
const CROWDED = 150

const props = defineProps({
  /** '' for the whole week; `c:<department>|<year>`, `t:<id>` or `r:<id>`. */
  focus: { type: String, default: '' },
  /**
   * { cohorts, teachers, rooms }: [{ value, label, sub, count, conflicts, section? }],
   * `section` naming the heading each falls under in the list.
   */
  groups: { type: Object, default: () => ({ cohorts: [], teachers: [], rooms: [] }) },
  /** Lectures in the whole week. */
  total: { type: Number, default: 0 },
})

const emit = defineEmits(['update:focus'])

const { t } = useI18n()
const { groupChoices } = useOptionGroups()
const selectEl = ref(null)

const kind = computed(() => PREFIX[props.focus.slice(0, 1)] ?? 'all')
const items = computed(() => (kind.value === 'all' ? [] : (props.groups[kind.value] ?? [])))
const byValue = computed(() => new Map(items.value.map((item) => [item.value, item])))
const current = computed(() => byValue.value.get(props.focus) ?? null)

const kindList = computed(() => [
  { kind: 'all', count: props.total },
  { kind: 'cohorts', count: props.groups.cohorts?.length ?? 0 },
  { kind: 'teachers', count: props.groups.teachers?.length ?? 0 },
  { kind: 'rooms', count: props.groups.rooms?.length ?? 0 },
])

/**
 * A kind's list under its headings, as every list is grouped. A department's
 * years keep their own order; teachers and rooms are put in alphabetical
 * order under theirs.
 */
function sectionsOf(which) {
  return groupChoices(which === 'all' ? [] : (props.groups[which] ?? []), {
    value: (item) => item.value,
    label: (item) => item.label,
    heading: (item) => item.section,
    keepOrder: which === 'cohorts',
  })
}

const sections = computed(() => sectionsOf(kind.value))
/** The list in the order it is shown, which the arrows step through. */
const ordered = computed(() =>
  sections.value.flatMap((section) => section.options.map((option) => option.value)),
)
const position = computed(() => ordered.value.indexOf(props.focus))

/* ---- Moving between them ---------------------------------------------------------------- */

/** The item last shown of each kind, so coming back to a kind returns to it. */
const lastOf = ref({})
watch(
  () => props.focus,
  (value) => {
    const group = PREFIX[value.slice(0, 1)]
    if (group) lastOf.value = { ...lastOf.value, [group]: value }
  },
  { immediate: true },
)

function pickKind(value) {
  if (value === 'all') {
    emit('update:focus', '')
    return
  }
  if (value === kind.value) {
    // The kind already shown: its list is opened.
    if (!openSelectMenu(selectEl.value)) selectEl.value?.focus()
    return
  }
  const list = props.groups[value] ?? []
  const remembered = list.find((item) => item.value === lastOf.value[value])
  // Else the first one in the list as it is shown.
  const chosen = remembered?.value ?? sectionsOf(value)[0]?.options[0]?.value
  if (chosen) emit('update:focus', chosen)
}

function step(delta) {
  const next = ordered.value[position.value + delta]
  if (next) emit('update:focus', next)
}
</script>

<style scoped>
.sc {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  min-width: 0;
  padding: 8px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background:
    radial-gradient(
      120% 140% at 100% 0%,
      color-mix(in srgb, var(--ot-brand-500) 7%, transparent),
      transparent 60%
    ),
    color-mix(in srgb, var(--ot-surface) 92%, transparent);
  box-shadow: var(--ot-shadow-sm);
}

/* ---- The kinds ------------------------------------------------------------------------ */

.sc__kinds {
  display: flex;
  flex: none;
  gap: 4px;
  padding: 3px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
}

.sc__kind {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 34px;
  padding: 0 12px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: transparent;
  font: inherit;
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--ot-text-soft);
  white-space: nowrap;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.sc__kind small {
  min-width: 22px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.64rem;
  text-align: center;
  font-variant-numeric: tabular-nums;
}

.sc__kind:hover:not(:disabled) {
  color: var(--ot-text);
}

.sc__kind.is-on {
  background: var(--ot-surface);
  color: var(--ot-brand-700, #4a32cf);
  box-shadow: 0 2px 8px -3px rgba(40, 30, 120, 0.3);
}

.sc__kind.is-on small {
  background: color-mix(in srgb, var(--ot-brand-500) 14%, var(--ot-surface));
}

.sc__kind:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.sc__kind:focus-visible,
.sc__step:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- The one shown, with its neighbours a click away ----------------------------------- */

.sc__picker {
  display: flex;
  flex: 1 1 320px;
  align-items: flex-start;
  gap: 6px;
  min-width: 0;
}

.sc__step {
  display: grid;
  flex: none;
  place-items: center;
  width: 38px;
  height: 42px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface);
  color: var(--ot-text-soft);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.sc__step:hover:not(:disabled) {
  background: var(--ot-brand-50);
  color: var(--ot-brand-700, #4a32cf);
}

.sc__step:disabled {
  opacity: 0.4;
  cursor: default;
}

html[dir='ltr'] .sc__step i {
  transform: scaleX(-1);
}

/* The browser's own list, in a field like the other lists of the site. */
.sc__pickbox {
  display: grid;
  flex: 1 1 auto;
  gap: 3px;
  min-width: 0;
}

.sc__field {
  position: relative;
  display: flex;
  align-items: center;
  min-width: 0;
}

.sc__icon {
  position: absolute;
  inset-inline-start: 12px;
  color: var(--ot-brand-500);
  pointer-events: none;
}

.sc__select {
  width: 100%;
  min-width: 0;
  min-height: 42px;
  padding-block: 0;
  padding-inline: 36px 34px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface);
  font: inherit;
  font-size: 0.86rem;
  font-weight: 600;
  color: var(--ot-text);
  text-overflow: ellipsis;
  appearance: none;
  cursor: pointer;
  transition: border-color var(--ot-d-fast) var(--ot-ease);
}

.sc__select:hover {
  border-color: var(--ot-brand-300);
}

.sc__select:focus-visible {
  outline: none;
  border-color: var(--ot-brand-300);
  box-shadow: var(--ot-ring);
}

.sc__about {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 2px 8px;
  margin: 0;
  padding-inline: 4px;
  font-size: 0.7rem;
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sc__clash {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 4px;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-danger) 12%, var(--ot-surface));
  color: var(--ot-danger);
  font-size: 0.68rem;
  font-weight: 600;
}

.sc__chev {
  position: absolute;
  inset-inline-end: 12px;
  font-size: 0.72rem;
  color: var(--ot-text-muted);
  pointer-events: none;
}

.sc__all {
  display: flex;
  flex: 1 1 260px;
  align-items: center;
  gap: 8px;
  min-width: 0;
  margin: 0;
  font-size: 0.76rem;
  font-weight: 600;
  line-height: 1.5;
  color: var(--ot-text-muted);
}

.sc__all i {
  flex: none;
  color: var(--ot-brand-500);
}

/* ---- A phone: the kinds across, the one shown below ------------------------------------- */

@media (max-width: 760px) {
  .sc {
    padding: 6px;
  }

  .sc__kinds {
    flex: 1 1 100%;
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }

  .sc__kind {
    flex-direction: column;
    justify-content: center;
    gap: 2px;
    min-height: 48px;
    padding: 4px 2px;
    font-size: 0.68rem;
  }

  .sc__kind-name {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  .sc__picker,
  .sc__all {
    flex: 1 1 100%;
  }

  .sc__step {
    width: 40px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sc__kind,
  .sc__step,
  .sc__select {
    transition: none;
  }
}
</style>
