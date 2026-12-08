<template>
  <section class="panel">
    <header class="panel__head">
      <h2 class="panel__title">
        {{ t(`${KEY}.title`) }}
        <span class="panel__count">{{ shapedDays.length }}/{{ studyDays.length }}</span>
      </h2>
      <p class="panel__hint">{{ t(`${KEY}.hint`) }}</p>
    </header>

    <p v-if="loadError" class="ds__note is-bad">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>{{ loadError }}
    </p>

    <p v-else-if="!studyDays.length" class="ds__note">
      <i class="bi bi-calendar-x" aria-hidden="true"></i>{{ t(`${KEY}.noStudyDays`) }}
    </p>

    <ul v-else class="ds__list">
      <li v-for="day in studyDays" :key="day" class="ds__day">
        <div class="ds__head">
          <b class="ds__name">{{ t(`pages.constraintsManagement.dayNames.${day}`) }}</b>
          <span class="ds__reads">{{ reads(day) }}</span>
          <button
            v-if="!disabled && forDay(day).length < maxPerDay"
            type="button"
            class="ds__add"
            @click="$emit('add', day)"
          >
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            {{ forDay(day).length ? t(`${KEY}.addAnother`) : t(`${KEY}.shapeIt`) }}
          </button>
        </div>

        <!-- The day drawn to scale, so a shape can be checked by eye -->
        <div class="ds__bar" :aria-label="reads(day)">
          <span
            v-for="slot in forDay(day)"
            :key="`bar-${slot.key}`"
            class="ds__open"
            :class="[`is-${slot.kind}`, { 'is-off': !slot.is_active }]"
            :style="spanOf(slot)"
          ></span>
        </div>

        <div v-if="forDay(day).length" class="ds__slots">
          <div
            v-for="slot in forDay(day)"
            :key="slot.key"
            class="ds__slot"
            :class="{ 'is-off': !slot.is_active, 'is-bad': Boolean(issues[slot.key]) }"
          >
            <label class="ds__field">
              <span class="ds__label">{{ t(`${KEY}.from`) }}</span>
              <input
                class="ds__input"
                :disabled="disabled"
                type="time"
                :value="slot.starts_at"
                @input="$emit('update', slot.key, { starts_at: $event.target.value })"
              />
            </label>

            <label class="ds__field">
              <span class="ds__label">{{ t(`${KEY}.to`) }}</span>
              <input
                class="ds__input"
                :disabled="disabled"
                type="time"
                :value="slot.ends_at"
                @input="$emit('update', slot.key, { ends_at: $event.target.value })"
              />
            </label>

            <label class="ds__field">
              <span class="ds__label">{{ t(`${KEY}.kind`) }}</span>
              <select
                class="ds__input"
                :disabled="disabled"
                :value="slot.kind"
                @change="$emit('update', slot.key, { kind: $event.target.value })"
              >
                <option v-for="kind in kinds" :key="kind" :value="kind">
                  {{ t(`${KEY}.kinds.${kind}`) }}
                </option>
              </select>
            </label>

            <label class="ds__switch">
              <input
                type="checkbox"
                :checked="slot.is_active"
                :disabled="disabled"
                @change="$emit('update', slot.key, { is_active: $event.target.checked })"
              />
              <span>{{ t(`${KEY}.open`) }}</span>
            </label>

            <button
              v-if="!disabled"
              type="button"
              class="ds__remove"
              :aria-label="t(`${KEY}.remove`)"
              :title="t(`${KEY}.remove`)"
              @click="$emit('remove', slot.key)"
            >
              <i class="bi bi-trash3" aria-hidden="true"></i>
            </button>

            <p v-if="issues[slot.key]" class="ds__issue">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
              {{ issues[slot.key] }}
            </p>
          </div>
        </div>
      </li>
    </ul>
  </section>
</template>

<script setup>
/**
 * The shape of each teaching day.
 *
 * Not a row of fixed periods: a lecture is as long as it needs to be. What a
 * day says here is *when it is open* — Thursday ending at noon, an evening
 * session, an afternoon that belongs to the labs — and lectures then sit
 * anywhere inside those stretches. A day nobody has shaped is open from the
 * first hour to the last, and says so.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.constraintsManagement.shape'

const props = defineProps({
  /** [{ key, day_value, starts_at, ends_at, kind, is_active }] */
  slots: { type: Array, default: () => [] },
  kinds: { type: Array, default: () => ['standard'] },
  studyDays: { type: Array, default: () => [] },
  /** The hours the whole week sits inside. */
  bounds: { type: Object, default: () => ({ start: '08:00', end: '16:00' }) },
  maxPerDay: { type: Number, default: 6 },
  issues: { type: Object, default: () => ({}) },
  loadError: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
})

defineEmits(['add', 'update', 'remove'])

const { t } = useI18n()

function minutes(time) {
  const match = /^(\d{1,2}):(\d{2})$/.exec(`${time ?? ''}`.trim())
  return match ? Number(match[1]) * 60 + Number(match[2]) : NaN
}

function forDay(day) {
  return props.slots
    .filter((slot) => slot.day_value === day)
    .sort((a, b) => minutes(a.starts_at) - minutes(b.starts_at))
}

const shapedDays = computed(() => props.studyDays.filter((day) => forDay(day).length > 0))

/** Where a stretch sits along the day, as a share of it. */
function spanOf(slot) {
  const from = minutes(props.bounds.start)
  const to = minutes(props.bounds.end)
  const span = Math.max(1, to - from)
  const start = Math.max(0, ((minutes(slot.starts_at) - from) / span) * 100)
  const width = Math.max(0.5, ((minutes(slot.ends_at) - minutes(slot.starts_at)) / span) * 100)

  return { insetInlineStart: `${start}%`, inlineSize: `${Math.min(width, 100 - start)}%` }
}

/** The day in one line, which is how somebody checks a shape at a glance. */
function reads(day) {
  const open = forDay(day).filter((slot) => slot.is_active)
  if (!open.length) {
    return forDay(day).length
      ? t(`${KEY}.readsClosed`)
      : t(`${KEY}.readsAllDay`, { from: props.bounds.start, to: props.bounds.end })
  }

  return open.map((slot) => `${slot.starts_at}–${slot.ends_at}`).join(' · ')
}
</script>

<style scoped>
.ds__list {
  display: grid;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ds__day {
  display: grid;
  gap: 8px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md, 16px);
  background: var(--ot-surface-2);
}

.ds__head {
  display: flex;
  align-items: center;
  gap: 10px;
}

.ds__name {
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.ds__reads {
  flex: 1;
  min-inline-size: 0;
  font-size: 0.72rem;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ds__add {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 4px 10px;
  border: 1px dashed var(--ot-brand-300);
  border-radius: var(--ot-r-pill);
  background: transparent;
  color: var(--ot-brand-600);
  font: inherit;
  font-size: 0.7rem;
  font-weight: 700;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.ds__add:hover,
.ds__add:focus-visible {
  background: var(--ot-brand-50);
  outline: none;
}

/* The day to scale: the open stretches against the whole teaching day. */
.ds__bar {
  position: relative;
  block-size: 10px;
  border-radius: var(--ot-r-pill);
  background: repeating-linear-gradient(
    -45deg,
    var(--ot-surface-3) 0 6px,
    color-mix(in srgb, var(--ot-surface-3) 50%, var(--ot-surface)) 6px 12px
  );
  overflow: hidden;
}

.ds__open {
  position: absolute;
  inset-block: 0;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-400);
}

.ds__open.is-lab {
  background: var(--ot-violet, #8b5cf6);
}

.ds__open.is-evening {
  background: var(--ot-amber, #f59e0b);
}

.ds__open.is-off {
  opacity: 0.3;
}

.ds__slots {
  display: grid;
  gap: 6px;
}

.ds__slot {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 10px;
  padding: 8px 10px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-sm, 12px);
  background: var(--ot-surface);
}

.ds__slot.is-off {
  opacity: 0.62;
}

.ds__slot.is-bad {
  border-color: color-mix(in srgb, var(--ot-danger, #b91c1c) 45%, var(--ot-border));
}

.ds__field {
  display: grid;
  gap: 3px;
}

.ds__label {
  font-size: 0.64rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.ds__input {
  padding: 6px 9px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm, 12px);
  background: var(--ot-surface-2);
  color: var(--ot-text);
  font: inherit;
  font-size: 0.78rem;
}

.ds__switch {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding-block-end: 6px;
  font-size: 0.72rem;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.ds__remove {
  margin-inline-start: auto;
  display: grid;
  place-items: center;
  inline-size: 28px;
  block-size: 28px;
  border: none;
  border-radius: var(--ot-r-sm, 12px);
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
}

.ds__remove:hover,
.ds__remove:focus-visible {
  background: color-mix(in srgb, var(--ot-danger, #b91c1c) 10%, transparent);
  color: var(--ot-danger, #b91c1c);
  outline: none;
}

.ds__issue {
  flex-basis: 100%;
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  color: var(--ot-danger, #b91c1c);
  font-size: 0.7rem;
  font-weight: 700;
}

.ds__note {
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

.ds__note.is-bad {
  border-style: solid;
  border-color: color-mix(in srgb, var(--ot-danger, #b91c1c) 35%, var(--ot-border));
  color: var(--ot-danger, #b91c1c);
}

@media (prefers-reduced-motion: reduce) {
  .ds__add {
    transition: none;
  }
}
</style>
