<template>
  <section class="ct">
    <header class="ct__head">
      <h3 class="ct__title">{{ t(`${KEY}.closed.title`) }}</h3>
      <p class="ct__hint">{{ t(`${KEY}.closed.${readonly ? 'hintRead' : 'hint'}`) }}</p>
    </header>

    <ul v-if="blocks.length" class="ct__list">
      <li
        v-for="block in blocks"
        :key="block.id"
        class="ct__row"
        :class="{ 'is-unexplained': !block.reason_code && !block.reason }"
      >
        <span class="ct__when">
          <strong>{{ dayLabels[block.day] ?? block.day }}</strong>
          <bdi dir="ltr">{{ block.start }}–{{ block.end }}</bdi>
        </span>

        <template v-if="readonly">
          <span class="ct__reason" :class="{ 'is-none': !block.reason_code }">
            <i
              :class="block.reason_code ? 'bi bi-tag' : 'bi bi-question-circle'"
              aria-hidden="true"
            ></i>
            {{ t(`${KEY}.reasons.${block.reason_code || 'none'}`) }}
          </span>
          <span v-if="block.reason" class="ct__said">{{ block.reason }}</span>
        </template>

        <span v-else class="ct__select">
          <select
            :aria-label="
              t(`${KEY}.closed.reasonFor`, {
                day: dayLabels[block.day] ?? block.day,
                start: block.start,
                end: block.end,
              })
            "
            :disabled="disabled"
            :value="block.reason_code ?? ''"
            @change="$emit('reason', block, $event.target.value || null, block.reason)"
          >
            <option value="">{{ t(`${KEY}.reasons.none`) }}</option>
            <option v-for="code in reasons" :key="code" :value="code">
              {{ t(`${KEY}.reasons.${code}`) }}
            </option>
          </select>
          <i class="bi bi-chevron-down" aria-hidden="true"></i>
        </span>

        <input
          v-if="!readonly"
          class="ct__note"
          :aria-label="t(`${KEY}.closed.noteFor`, { day: dayLabels[block.day] ?? block.day })"
          :disabled="disabled"
          :maxlength="LIMITS.reason"
          :placeholder="t(`${KEY}.closed.notePlaceholder`)"
          type="text"
          :value="block.reason ?? ''"
          @change="$emit('reason', block, block.reason_code, $event.target.value)"
        />
      </li>
    </ul>
    <p v-else class="ct__none">
      <i class="bi bi-emoji-smile" aria-hidden="true"></i>
      {{ t(`${KEY}.closed.none`) }}
    </p>
  </section>
</template>

<script setup>
/**
 * The closed times, one line for each stretch of a day closed for the same
 * reason, each with its reason and a few words: whoever builds the timetable
 * reads why, and a stretch with no reason is marked so it is not forgotten.
 */
import { useI18n } from 'vue-i18n'
import { KEY, LIMITS } from '@/features/instructor-preferences/lib/availability'

defineProps({
  blocks: { type: Array, default: () => [] },
  dayLabels: { type: Object, default: () => ({}) },
  reasons: { type: Array, default: () => [] },
  disabled: { type: Boolean, default: false },
  /** A record to read, not a form: the reason and the words as text. */
  readonly: { type: Boolean, default: false },
})

defineEmits(['reason'])

const { t } = useI18n()
</script>

<style scoped>
.ct {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 10px;
}

.ct__title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.ct__hint {
  margin: 2px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.ct__list {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ct__row {
  display: grid;
  grid-template-columns: minmax(120px, 0.8fr) minmax(150px, 1fr) minmax(0, 1.4fr);
  align-items: center;
  gap: 8px 10px;
  padding: 8px 10px;
  border: 1px solid var(--ot-border);
  border-inline-start: 3px solid #f87171;
  border-radius: 10px;
  background: var(--ot-surface);
}

.ct__row.is-unexplained {
  border-inline-start-color: #f59e0b;
}

.ct__when {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 8px;
  min-width: 0;
  font-size: var(--ot-t-xs);
}

.ct__when strong {
  font-weight: 600;
  color: var(--ot-text);
}

.ct__when bdi {
  font-weight: 600;
  color: #b91c1c;
  font-variant-numeric: tabular-nums;
}

.ct__select {
  position: relative;
  display: flex;
  align-items: center;
  min-width: 0;
}

.ct__select select,
.ct__note {
  width: 100%;
  min-width: 0;
  height: 34px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 9px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.ct__select select {
  padding-inline: 10px 28px;
  font-weight: 600;
  appearance: none;
  cursor: pointer;
}

.ct__select i {
  position: absolute;
  inset-inline-end: 10px;
  font-size: 10px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.ct__note {
  padding: 0 10px;
}

.ct__reason {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.ct__reason i {
  color: #b91c1c;
}

.ct__reason.is-none,
.ct__reason.is-none i {
  color: #b45309;
}

.ct__said {
  min-width: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
  overflow-wrap: anywhere;
}

.ct__select select:focus-visible,
.ct__note:focus-visible {
  outline: none;
  border-color: var(--ot-emerald);
}

.ct__none {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 12px 14px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: 10px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

@media (max-width: 640px) {
  .ct__row {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr);
    grid-template-areas:
      'when select'
      'note note';
  }

  /* A stretch with no words of its own takes one line. */
  .ct__row:not(:has(.ct__note, .ct__said)) {
    grid-template-areas: 'when select';
  }

  .ct__when {
    grid-area: when;
  }

  .ct__select,
  .ct__reason {
    grid-area: select;
  }

  .ct__note,
  .ct__said {
    grid-area: note;
  }
}
</style>
