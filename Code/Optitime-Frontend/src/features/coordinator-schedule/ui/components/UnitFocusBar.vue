<template>
  <section
    class="ufb"
    :class="[`is-${kind || 'whole'}`, { 'is-focused': Boolean(item) }]"
    :style="item?.hue !== undefined ? { '--h': item.hue } : null"
    :aria-label="t(`${KEY}.label`)"
  >
    <!-- What the board shows now. -->
    <div class="ufb__now">
      <span class="ufb__icon" aria-hidden="true"><i :class="ICONS[kind || 'whole']"></i></span>
      <div class="ufb__text">
        <span class="ufb__eyebrow">{{ t(`${KEY}.eyebrow.${kind || 'whole'}`) }}</span>
        <h2 class="ufb__title">{{ item ? item.label : unitName || t(`${KEY}.whole`) }}</h2>
        <p class="ufb__sub">{{ summary }}</p>
        <span v-if="item?.meter !== undefined" class="ufb__meter" aria-hidden="true"
          ><span
            :class="{ 'is-over': item.over }"
            :style="{ inlineSize: `${Math.round(Math.min(1, item.meter) * 100)}%` }"
          ></span
        ></span>
      </div>
    </div>

    <div class="ufb__tools">
      <!-- Through the list one by one: each cohort's week in turn, say. -->
      <div v-if="item" class="ufb__step" role="group" :aria-label="t(`${KEY}.step`)">
        <button
          type="button"
          class="ufb__arrow"
          :disabled="position <= 0"
          :title="t(`${KEY}.prev`)"
          :aria-label="t(`${KEY}.prev`)"
          @click="step(-1)"
        >
          <i class="bi bi-chevron-left" aria-hidden="true"></i>
        </button>
        <span class="ufb__pos">{{
          t(`${KEY}.position`, { n: position + 1, total: list.length })
        }}</span>
        <button
          type="button"
          class="ufb__arrow"
          :disabled="position >= list.length - 1"
          :title="t(`${KEY}.next`)"
          :aria-label="t(`${KEY}.next`)"
          @click="step(1)"
        >
          <i class="bi bi-chevron-right" aria-hidden="true"></i>
        </button>
      </div>
      <button v-if="item" type="button" class="ufb__btn" @click="$emit('focus', '')">
        <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
        <span>{{ t(`${KEY}.clear`) }}</span>
      </button>
      <button
        type="button"
        class="ufb__btn ufb__btn--go"
        :disabled="!canExport"
        @click="$emit('export')"
      >
        <i class="bi bi-box-arrow-up" aria-hidden="true"></i>
        <span>{{ t(`${KEY}.export`) }}</span>
      </button>
    </div>

    <!-- Narrower screens, where the explorer is not beside the board: the kind, then which. -->
    <div class="ufb__pick">
      <div class="ufb__kinds" role="group" :aria-label="t(`${KEY}.kind`)">
        <button
          v-for="name in KIND_NAMES"
          :key="name"
          type="button"
          class="ufb__kind"
          :class="{ 'is-on': pickKind === name }"
          :aria-pressed="pickKind === name ? 'true' : 'false'"
          @click="pickKind = name"
        >
          <i :class="ICONS[name]" aria-hidden="true"></i>
          <span>{{ t(`pages.timetableStudio.explorer.tabs.${name}`) }}</span>
          <small>{{ (groups[name] ?? []).length }}</small>
        </button>
      </div>
      <label class="ufb__select">
        <span class="ot-visually-hidden">{{ t(`${KEY}.which`) }}</span>
        <select
          :aria-label="t(`${KEY}.which`)"
          :value="kind === pickKind ? focus : ''"
          @change="$emit('focus', $event.target.value)"
        >
          <option value="">{{ t(`${KEY}.whole`) }}</option>
          <GroupedOptions :groups="choices" />
        </select>
        <i class="bi bi-chevron-down ufb__chev" aria-hidden="true"></i>
      </label>
    </div>
  </section>
</template>

<script setup>
/**
 * Above a unit's published week: what the board shows (the whole week, or
 * one cohort, teacher or room) with what it holds, a step to the one before
 * or after in its list, a way back to the whole week, and the export. Where
 * the explorer is not beside the board, it also picks the part to show.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { useOptionGroups } from '@/lib/useOptionGroups'

const KEY = 'pages.unitTimetable.focus'
const KIND_NAMES = ['cohorts', 'teachers', 'rooms']
const ICONS = {
  whole: 'bi bi-calendar2-range',
  cohorts: 'bi bi-mortarboard',
  teachers: 'bi bi-person-video3',
  rooms: 'bi bi-door-open',
}

const props = defineProps({
  /** { cohorts, teachers, rooms }: [{ value, label, section, sub, meter?, over?, hue? }] */
  groups: { type: Object, default: () => ({ cohorts: [], teachers: [], rooms: [] }) },
  /** The part shown ('' for the whole week). */
  focus: { type: String, default: '' },
  /** Its list's entry, or null. */
  item: { type: Object, default: null },
  /** Its kind: 'cohorts', 'teachers', 'rooms' or ''. */
  kind: { type: String, default: '' },
  /** What the week shown holds, in words. */
  summary: { type: String, default: '' },
  unitName: { type: String, default: '' },
  canExport: { type: Boolean, default: true },
})

const emit = defineEmits(['focus', 'export'])

const { t } = useI18n()
const { groupChoices } = useOptionGroups()

/** The kind the narrow picker lists: the part's own, else cohorts. */
const pickKind = ref(props.kind || 'cohorts')
watch(
  () => props.kind,
  (kind) => {
    if (kind) pickKind.value = kind
  },
)

const choices = computed(() =>
  groupChoices(props.groups[pickKind.value] ?? [], {
    value: (entry) => entry.value,
    label: (entry) => entry.label,
    heading: (entry) => entry.section,
    // A department's years keep their own order.
    keepOrder: pickKind.value === 'cohorts',
  }),
)

const list = computed(() => props.groups[props.kind] ?? [])
const position = computed(() => list.value.findIndex((entry) => entry.value === props.focus))

function step(by) {
  const next = list.value[position.value + by]
  if (next) emit('focus', next.value)
}
</script>

<style scoped>
.ufb {
  --h: 248;
  --tone: hsl(var(--h) 70% 52%);
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: 12px 16px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background:
    linear-gradient(
      100deg,
      color-mix(in srgb, var(--tone) 9%, var(--ot-surface)) 0%,
      var(--ot-surface) 46%
    ),
    var(--ot-surface);
  box-shadow: var(--ot-shadow-xs);
  animation: ot-settle 420ms var(--ot-ease-out) backwards;
}

html[dir='rtl'] .ufb {
  background:
    linear-gradient(
      260deg,
      color-mix(in srgb, var(--tone) 9%, var(--ot-surface)) 0%,
      var(--ot-surface) 46%
    ),
    var(--ot-surface);
}

.ufb.is-whole {
  --tone: var(--ot-brand-500);
}

.ufb.is-teachers {
  --tone: #0891b2;
}

.ufb.is-rooms {
  --tone: #d97706;
}

.ufb__now {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
}

.ufb__icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 44px;
  height: 44px;
  border-radius: 14px;
  background: linear-gradient(140deg, color-mix(in srgb, var(--tone) 75%, #fff), var(--tone));
  color: #fff;
  font-size: var(--ot-t-lg);
  box-shadow: 0 8px 18px -10px var(--tone);
  transition: background var(--ot-d-base) var(--ot-ease);
}

.ufb__text {
  display: grid;
  gap: 1px;
  min-width: 0;
}

.ufb__eyebrow {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  color: color-mix(in srgb, var(--tone) 80%, var(--ot-text));
}

.ufb__title {
  margin: 0;
  overflow: hidden;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ufb__sub {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.ufb__meter {
  display: block;
  inline-size: min(220px, 100%);
  block-size: 5px;
  margin-block-start: 4px;
  border-radius: 3px;
  background: var(--ot-surface-3, #eef0fb);
  overflow: hidden;
}

.ufb__meter span {
  display: block;
  block-size: 100%;
  border-radius: inherit;
  background: var(--tone);
  transition: inline-size var(--ot-d-base) var(--ot-ease);
}

.ufb__meter span.is-over {
  background: #e11d48;
}

.ufb__tools {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
}

.ufb__step {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  padding: 3px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
}

.ufb__arrow {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: 0;
  border-radius: 50%;
  background: transparent;
  color: var(--ot-text-muted);
  cursor: pointer;
}

/* The one before is on the reading's start side. */
html[dir='rtl'] .ufb__arrow i {
  display: inline-block;
  transform: scaleX(-1);
}

.ufb__arrow:hover:not(:disabled) {
  background: var(--ot-brand-50);
  color: var(--ot-brand-700, #4a32cf);
}

.ufb__arrow:disabled {
  opacity: 0.35;
  cursor: default;
}

.ufb__pos {
  min-width: 64px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  text-align: center;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.ufb__btn {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  min-height: 40px;
  padding: 0 15px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  cursor: pointer;
  transition:
    transform var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.ufb__btn:hover:not(:disabled) {
  transform: translateY(-1px);
  box-shadow: var(--ot-shadow-sm);
}

.ufb__btn--go {
  border: 0;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
}

.ufb__btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.ufb__arrow:focus-visible,
.ufb__btn:focus-visible,
.ufb__kind:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- The picker, where the explorer is away ---------------------------------------------- */

.ufb__pick {
  display: none;
  grid-column: 1 / -1;
  grid-template-columns: auto minmax(0, 1fr);
  gap: 8px;
}

.ufb__kinds {
  display: inline-flex;
  gap: 2px;
  padding: 3px;
  border-radius: 12px;
  background: var(--ot-surface-2);
}

.ufb__kind {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  padding: 0 10px;
  border: 0;
  border-radius: 9px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.ufb__kind small {
  min-width: 20px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3, #eef0fb);
  font-size: var(--ot-t-2xs);
  text-align: center;
}

.ufb__kind.is-on {
  background: var(--ot-surface);
  color: var(--ot-brand-700, #4a32cf);
  box-shadow: var(--ot-shadow-xs);
}

.ufb__select {
  position: relative;
  display: flex;
  align-items: center;
  min-width: 0;
}

.ufb__select select {
  inline-size: 100%;
  min-height: 42px;
  padding-inline: 12px 34px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 12px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
}

.ufb__select select:focus-visible {
  border-color: var(--ot-brand-500);
  outline: none;
  box-shadow: var(--ot-ring);
}

.ufb__chev {
  position: absolute;
  inset-inline-end: 13px;
  font-size: 11px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

@media (max-width: 1099px) {
  .ufb__pick {
    display: grid;
  }
}

@media (max-width: 640px) {
  .ufb {
    grid-template-columns: minmax(0, 1fr);
  }

  .ufb__tools {
    justify-content: stretch;
  }

  .ufb__tools > * {
    flex: 1 1 auto;
    justify-content: center;
  }

  .ufb__pick {
    grid-template-columns: minmax(0, 1fr);
  }

  .ufb__kinds {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .ufb__kind {
    justify-content: center;
    padding: 0 6px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ufb {
    animation: none;
  }
}
</style>
