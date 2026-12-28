<template>
  <li
    class="qc"
    :class="{
      'is-new': row.isNew,
      'is-removed': row.removed,
      'is-wrong': Boolean(problem),
    }"
  >
    <div class="qc__main">
      <bdi class="qc__code" dir="ltr">{{ row.course.code }}</bdi>

      <div class="qc__title">
        <p class="qc__name">{{ localName(row.course) }}</p>
        <p class="qc__meta">
          <span v-if="row.isNew" class="qc__tag qc__tag--new">{{ t(`${KEY}.courses.new`) }}</span>
          <span v-if="row.course.department" class="qc__dept">{{
            localName(row.course.department)
          }}</span>
          <span v-if="row.teaching?.sections" class="qc__tag qc__tag--teaching">
            <i class="bi bi-easel" aria-hidden="true"></i>
            {{
              row.teaching.offered
                ? t(countKey(`${KEY}.courses.teaching`, row.teaching.sections), {
                    count: row.teaching.sections,
                  })
                : t(`${KEY}.courses.notOffered`)
            }}
          </span>
          <span
            v-if="row.source === 'assigned'"
            class="qc__tag"
            :title="t(`${KEY}.courses.fromAssignmentsHint`)"
          >
            <i class="bi bi-clock-history" aria-hidden="true"></i>
            {{ t(`${KEY}.courses.fromAssignments`) }}
          </span>
          <span v-else-if="setByName" class="qc__by">
            {{ t(`${KEY}.courses.setBy`, { name: setByName }) }}
          </span>
        </p>
      </div>

      <template v-if="mode === 'manage'">
        <button
          v-if="row.removed"
          type="button"
          class="qc__undo"
          :disabled="disabled"
          @click="$emit('restore')"
        >
          <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
          {{ t(`${KEY}.courses.undo`) }}
        </button>
        <button
          v-else
          type="button"
          class="qc__remove"
          :aria-label="t(`${KEY}.courses.remove`, { code: row.course.code })"
          :disabled="disabled"
          :title="t(`${KEY}.courses.remove`, { code: row.course.code })"
          @click="$emit('remove')"
        >
          <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
      </template>
    </div>

    <div class="qc__foot">
      <!-- The parts of the course they teach -->
      <span
        v-if="mode === 'manage'"
        class="qc__parts"
        role="group"
        :aria-label="t(`${KEY}.courses.partsLabel`)"
      >
        <button
          v-for="part in COMPONENTS"
          :key="part"
          type="button"
          class="qc__part"
          :class="[`is-${part}`, { 'is-on': row.components.includes(part) }]"
          :aria-pressed="row.components.includes(part) ? 'true' : 'false'"
          :disabled="
            disabled ||
            row.removed ||
            (part === 'lab' && !row.course.has_lab && !row.components.includes('lab'))
          "
          :title="part === 'lab' && !row.course.has_lab ? t(`${KEY}.courses.noLab`) : ''"
          @click="$emit('toggle', part)"
        >
          <i
            :class="row.components.includes(part) ? 'bi bi-check2' : PART_ICONS[part]"
            aria-hidden="true"
          ></i>
          {{ t(`${KEY}.parts.${part}`) }}
        </button>
      </span>
      <span v-else class="qc__parts">
        <span
          v-for="part in row.components"
          :key="part"
          class="qc__part is-on is-static"
          :class="`is-${part}`"
        >
          <i :class="PART_ICONS[part]" aria-hidden="true"></i>
          {{ t(`${KEY}.parts.${part}`) }}
        </span>
      </span>

      <!-- How much the teacher would like it: theirs to say -->
      <span class="qc__pref">
        <span class="qc__pref-label">{{
          mode === 'own' ? t(`${KEY}.courses.yourPreference`) : t(`${KEY}.courses.theirPreference`)
        }}</span>
        <span v-if="row.isNew && mode !== 'own'" class="qc__unsaid">{{
          t(`${KEY}.courses.notSaid`)
        }}</span>
        <PreferenceStars
          v-else
          :disabled="disabled"
          :label="t(`${KEY}.courses.preferenceFor`, { code: row.course.code })"
          :model-value="row.preference"
          :read-only="mode !== 'own'"
          @update:model-value="$emit('preference', $event)"
        />
      </span>
    </div>

    <p v-if="row.removed" class="qc__note">
      <i class="bi bi-dash-circle" aria-hidden="true"></i>
      {{ t(`${KEY}.courses.willRemove`) }}
    </p>
    <p v-else-if="problem" class="qc__error" role="alert">
      <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
      {{ t(`${KEY}.errors.course.${problem}`) }}
    </p>
  </li>
</template>

<script setup>
/**
 * One course a teacher can teach: which parts of it (theory, lab), whether
 * they teach it this term, who listed it, and how much the teacher would
 * like to. Whoever keeps the profile sets the parts and takes it off (with a
 * way back until saving); the teacher sets the stars; anyone else reads.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'
import { COMPONENTS, KEY } from '@/features/instructors/lib/teachingProfile'
import PreferenceStars from '@/features/instructors/ui/components/PreferenceStars.vue'
import { localName } from '@/lib/names'

const PART_ICONS = { theory: 'bi bi-easel2', lab: 'bi bi-cpu' }

const props = defineProps({
  row: { type: Object, required: true },
  /** manage: parts and removal; own: the teacher's stars; view: nothing to change. */
  mode: { type: String, default: 'view' },
  /** What stops it being saved, as a key under errors.course. */
  problem: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
})

defineEmits(['toggle', 'remove', 'restore', 'preference'])

const { t, locale } = useI18n()

const setByName = computed(() => {
  const by = props.row.setBy
  if (!by) return ''
  return (locale.value === 'ar' ? by.name || by.name_en : by.name_en || by.name) || ''
})
</script>

<style scoped>
.qc {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 10px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-fast) var(--ot-ease);
}

.qc.is-new {
  border-color: color-mix(in srgb, var(--ot-emerald) 45%, var(--ot-border));
  background: color-mix(in srgb, var(--ot-emerald) 4%, var(--ot-surface));
}

.qc.is-removed {
  border-style: dashed;
  background: var(--ot-surface-2);
}

.qc.is-removed .qc__title,
.qc.is-removed .qc__foot {
  opacity: 0.5;
}

.qc.is-removed .qc__name {
  text-decoration: line-through;
}

.qc.is-wrong {
  border-color: color-mix(in srgb, var(--ot-danger) 45%, var(--ot-border));
}

/* ---- The course ----------------------------------------------------------------------- */

.qc__main {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  min-width: 0;
}

.qc__code {
  flex: none;
  min-width: 62px;
  padding: 3px 8px;
  border-radius: 8px;
  background: color-mix(in srgb, var(--ot-emerald) 12%, transparent);
  color: #047857;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  text-align: center;
}

.qc__title {
  flex: 1;
  min-width: 0;
}

.qc__name {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.qc__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.qc__dept {
  font-weight: 600;
}

.qc__tag {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-weight: 600;
  white-space: nowrap;
}

.qc__tag--new {
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.qc__tag--teaching {
  background: color-mix(in srgb, var(--ot-brand-500) 11%, transparent);
  color: var(--ot-brand-700);
}

.qc__by {
  font-style: italic;
}

.qc__remove,
.qc__undo {
  flex: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  height: 30px;
  border: none;
  border-radius: 9px;
  font: inherit;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.qc__remove {
  width: 30px;
  background: transparent;
  color: var(--ot-text-faint);
  font-size: 12px;
}

.qc__remove:hover:not(:disabled) {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.qc__undo {
  padding: 0 10px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border-strong);
  color: var(--ot-text);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.qc__undo:hover:not(:disabled) {
  border-color: var(--ot-emerald);
  color: #047857;
}

.qc__remove:focus-visible,
.qc__undo:focus-visible,
.qc__part:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Its parts, and the teacher's wish ------------------------------------------------- */

.qc__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 14px;
}

.qc__parts {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 6px;
}

.qc__part {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 30px;
  padding: 0 11px;
  border: 1px solid var(--ot-border-strong);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.qc__part.is-on.is-theory {
  border-color: color-mix(in srgb, var(--ot-emerald) 50%, transparent);
  background: color-mix(in srgb, var(--ot-emerald) 12%, transparent);
  color: #047857;
}

.qc__part.is-on.is-lab {
  border-color: color-mix(in srgb, var(--ot-cyan) 50%, transparent);
  background: color-mix(in srgb, var(--ot-cyan) 13%, transparent);
  color: #0e7490;
}

.qc__part:disabled {
  cursor: not-allowed;
  opacity: 0.45;
}

.qc__part.is-static {
  height: 24px;
  padding: 0 9px;
  font-size: var(--ot-t-xs);
  cursor: default;
}

.qc__pref {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  min-width: 0;
}

.qc__pref-label {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  color: var(--ot-text-faint);
}

.qc__unsaid {
  font-size: var(--ot-t-xs);
  font-style: italic;
  color: var(--ot-text-faint);
}

.qc__note,
.qc__error {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.qc__note {
  color: var(--ot-text-muted);
}

.qc__error {
  color: #be123c;
}

@media (prefers-reduced-motion: reduce) {
  .qc,
  .qc__part,
  .qc__remove,
  .qc__undo {
    transition: none;
  }
}
</style>
