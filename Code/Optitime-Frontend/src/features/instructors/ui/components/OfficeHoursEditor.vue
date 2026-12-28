<template>
  <div class="oh">
    <TransitionGroup v-if="slots.length" tag="ul" name="oh-row" class="oh__list">
      <li
        v-for="(slot, index) in slots"
        :key="slot.key"
        class="oh__row"
        :class="{ 'is-read': readOnly, 'is-wrong': Boolean(problems[index]) }"
      >
        <!-- As it stands -->
        <template v-if="readOnly">
          <span class="oh__day">{{ t(`common.days.${slot.day}`) }}</span>
          <bdi class="oh__time" dir="ltr">{{ slot.start }}–{{ slot.end }}</bdi>
          <span class="oh__mode" :class="`is-${slot.mode}`">
            <i :class="MODE_ICONS[slot.mode]" aria-hidden="true"></i>
            {{ t(`${KEY}.office.modes.${slot.mode}`) }}
          </span>
          <span v-if="slot.note" class="oh__note">{{ slot.note }}</span>
        </template>

        <!-- Being set -->
        <template v-else>
          <label class="oh__select">
            <span class="ot-visually-hidden">{{ t(`${KEY}.office.day`) }}</span>
            <select
              :disabled="disabled"
              :value="slot.day"
              @change="$emit('change', index, 'day', $event.target.value)"
            >
              <option v-for="day in days" :key="day" :value="day">
                {{ t(`common.days.${day}`) }}
              </option>
            </select>
            <i class="bi bi-chevron-down" aria-hidden="true"></i>
          </label>

          <span class="oh__times">
            <label class="oh__time-field" :class="{ 'is-invalid': problems[index]?.start }">
              <span class="ot-visually-hidden">{{ t(`${KEY}.office.start`) }}</span>
              <input
                :aria-invalid="problems[index]?.start ? 'true' : undefined"
                :disabled="disabled"
                dir="ltr"
                step="300"
                type="time"
                :value="slot.start"
                @change="$emit('change', index, 'start', $event.target.value)"
              />
            </label>
            <span class="oh__dash" aria-hidden="true">–</span>
            <label class="oh__time-field" :class="{ 'is-invalid': problems[index]?.end }">
              <span class="ot-visually-hidden">{{ t(`${KEY}.office.end`) }}</span>
              <input
                :aria-invalid="problems[index]?.end ? 'true' : undefined"
                :disabled="disabled"
                dir="ltr"
                step="300"
                type="time"
                :value="slot.end"
                @change="$emit('change', index, 'end', $event.target.value)"
              />
            </label>
          </span>

          <span class="oh__modes" role="radiogroup" :aria-label="t(`${KEY}.office.mode`)">
            <button
              v-for="mode in SLOT_MODES"
              :key="mode"
              type="button"
              class="oh__mode-btn"
              role="radio"
              :class="{ 'is-on': slot.mode === mode }"
              :aria-checked="slot.mode === mode ? 'true' : 'false'"
              :disabled="disabled"
              :title="t(`${KEY}.office.modes.${mode}`)"
              @click="$emit('change', index, 'mode', mode)"
            >
              <i :class="MODE_ICONS[mode]" aria-hidden="true"></i>
              <span class="oh__mode-text">{{ t(`${KEY}.office.modes.${mode}`) }}</span>
            </button>
          </span>

          <button
            type="button"
            class="oh__remove"
            :aria-label="t(`${KEY}.office.remove`)"
            :disabled="disabled"
            :title="t(`${KEY}.office.remove`)"
            @click="$emit('remove', index)"
          >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>

          <label class="oh__note-field">
            <span class="ot-visually-hidden">{{ t(`${KEY}.office.note`) }}</span>
            <i class="bi bi-chat-left-text" aria-hidden="true"></i>
            <input
              :disabled="disabled"
              :maxlength="LIMITS.note"
              :placeholder="t(`${KEY}.office.notePlaceholder`)"
              type="text"
              :value="slot.note"
              @input="$emit('change', index, 'note', $event.target.value)"
            />
          </label>

          <p v-if="problems[index]" class="oh__error" role="alert">
            <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
            {{ t(`${KEY}.errors.slot.${Object.values(problems[index])[0]}`) }}
          </p>
        </template>
      </li>
    </TransitionGroup>

    <p v-else class="oh__empty">
      <i class="bi bi-cup-hot" aria-hidden="true"></i>
      {{ readOnly ? t(`${KEY}.office.noneRead`) : t(`${KEY}.office.none`) }}
    </p>

    <div class="oh__foot">
      <button
        v-if="!readOnly"
        type="button"
        class="oh__add"
        :disabled="disabled || slots.length >= LIMITS.officeSlots"
        @click="$emit('add')"
      >
        <i class="bi bi-plus-lg" aria-hidden="true"></i>
        {{ t(`${KEY}.office.add`) }}
      </button>
      <span v-if="slots.length" class="oh__sum">
        {{ t(`${KEY}.office.summary`, { count: slots.length, hours: hoursLabel }) }}
      </span>
    </div>
  </div>
</template>

<script setup>
/**
 * Office hours: the times a teacher is in their office (or online) for
 * students, each a day, a start and an end, how, and a short note. Set by the
 * teacher on their own page or by whoever keeps their profile, read by
 * everyone else; two on one day may not overlap.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY, LIMITS, SLOT_MODES, slotMinutes } from '@/features/instructors/lib/teachingProfile'
import { numberFormat } from '@/lib/formats'

const MODE_ICONS = { in_person: 'bi bi-person-workspace', online: 'bi bi-camera-video' }

const props = defineProps({
  slots: { type: Array, required: true },
  /** The days the week offers, in its order. */
  days: { type: Array, default: () => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'] },
  readOnly: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  /** What is wrong with a slot, by its place: { start | end | note: key }. */
  problems: { type: Object, default: () => ({}) },
})

defineEmits(['add', 'remove', 'change'])

const { t, locale } = useI18n()

const hoursLabel = computed(() =>
  numberFormat(locale.value, {
    maximumFractionDigits: 1,
  }).format(slotMinutes(props.slots) / 60),
)
</script>

<style scoped>
.oh {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 10px;
}

.oh__list {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

/* ---- A slot being set: day, hours, remove; how and the note under them --------------- */

.oh__row {
  display: grid;
  grid-template-columns: minmax(96px, 1fr) auto auto;
  grid-template-areas:
    'day times remove'
    'modes note note';
  align-items: center;
  gap: 8px 10px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.oh__row:focus-within {
  border-color: color-mix(in srgb, var(--ot-emerald) 45%, var(--ot-border));
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-emerald) 12%, transparent);
}

.oh__row.is-wrong {
  border-color: color-mix(in srgb, var(--ot-danger) 45%, var(--ot-border));
}

.oh__select {
  grid-area: day;
  position: relative;
  display: flex;
  align-items: center;
  min-width: 0;
}

.oh__select select {
  width: 100%;
  height: 36px;
  padding-inline: 10px 28px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 10px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
}

.oh__select i {
  position: absolute;
  inset-inline-end: 10px;
  font-size: 10px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.oh__times {
  grid-area: times;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  direction: ltr;
}

.oh__time-field input {
  width: 112px;
  height: 36px;
  padding: 0 8px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 10px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.oh__time-field.is-invalid input {
  border-color: var(--ot-danger);
  background: color-mix(in srgb, var(--ot-danger) 5%, var(--ot-surface));
}

.oh__select select:focus-visible,
.oh__time-field input:focus-visible,
.oh__note-field input:focus-visible {
  outline: none;
  border-color: var(--ot-emerald);
}

.oh__dash {
  color: var(--ot-text-faint);
  font-weight: 600;
}

.oh__modes {
  grid-area: modes;
  justify-self: start;
  display: inline-flex;
  padding: 2px;
  border-radius: 10px;
  background: var(--ot-surface-3);
}

.oh__mode-btn {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 32px;
  padding: 0 10px;
  border: none;
  border-radius: 8px;
  background: transparent;
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.oh__mode-btn.is-on {
  background: var(--ot-surface);
  color: #047857;
  box-shadow: var(--ot-shadow-xs);
}

.oh__mode-btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.oh__remove {
  grid-area: remove;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: var(--ot-text-faint);
  font-size: 12px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.oh__remove:hover:not(:disabled) {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.oh__remove:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.oh__note-field {
  grid-area: note;
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  color: var(--ot-text-faint);
  font-size: 12px;
}

.oh__note-field input {
  flex: 1;
  min-width: 0;
  height: 32px;
  padding: 0 10px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: 9px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.oh__error {
  grid-column: 1 / -1;
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

/* ---- A slot as it stands ------------------------------------------------------------ */

.oh__row.is-read {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 12px;
  padding: 10px 14px;
}

.oh__day {
  min-width: 72px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.oh__time {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #047857;
  font-variant-numeric: tabular-nums;
}

.oh__mode {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 2px 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.oh__mode.is-online {
  background: color-mix(in srgb, var(--ot-cyan) 14%, transparent);
  color: #0e7490;
}

.oh__note {
  flex-basis: 100%;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  overflow-wrap: anywhere;
}

/* ---- Nothing yet, and the way to add one ----------------------------------------------- */

.oh__empty {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 14px 16px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.oh__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 12px;
}

.oh__add {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 36px;
  padding: 0 14px;
  border: 1px dashed color-mix(in srgb, var(--ot-emerald) 55%, var(--ot-border-strong));
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-emerald) 6%, var(--ot-surface));
  color: #047857;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.oh__add:hover:not(:disabled) {
  background: color-mix(in srgb, var(--ot-emerald) 12%, var(--ot-surface));
}

.oh__add:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.oh__add:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.oh__sum {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

/* ---- Narrow: one thing to a line, the hours side by side ---------------------------------- */

@media (max-width: 560px) {
  .oh__row {
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-areas:
      'day remove'
      'times times'
      'modes modes'
      'note note';
  }

  .oh__times {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  }

  .oh__time-field input {
    width: 100%;
    min-width: 0;
  }
}

/* ---- Motion ------------------------------------------------------------------------------- */

.oh-row-enter-active,
.oh-row-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.oh-row-enter-from,
.oh-row-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

.oh-row-move {
  transition: transform var(--ot-d-base) var(--ot-ease);
}

@media (prefers-reduced-motion: reduce) {
  .oh-row-enter-active,
  .oh-row-leave-active,
  .oh-row-move {
    transition: none;
  }
}
</style>
