<template>
  <div class="ss">
    <div v-if="loading" class="ss__wait" aria-busy="true">
      <span v-for="n in 5" :key="n" class="ss__block" :style="{ '--i': n }"></span>
    </div>

    <p v-else-if="error" class="ss__error" role="alert">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
      {{ error }}
    </p>

    <template v-else-if="data">
      <dl class="ss__figures">
        <div
          v-for="figure in figures"
          :key="figure.key"
          class="ss__figure"
          :class="`is-${figure.key}`"
        >
          <dt>{{ t(`${KEY}.section.figures.${figure.key}`) }}</dt>
          <dd>{{ number(figure.value) }}</dd>
        </div>
      </dl>

      <ol class="ss__list">
        <li
          v-for="sitting in data.sittings"
          :key="sitting.id"
          :ref="(el) => markFocus(el, sitting)"
          class="ss__item"
          :class="{
            'is-focus': sitting.id === focus,
            'is-past': sitting.date < today,
            'is-cancelled': sitting.status === 'cancelled',
            'is-away': sitting.status === 'rescheduled',
            'is-makeup': sitting.kind === 'makeup',
            'is-moved': sitting.kind === 'moved',
          }"
        >
          <button
            type="button"
            class="ss__open"
            :aria-current="sitting.id === focus ? 'true' : undefined"
            @click="$emit('pick', sitting.id)"
          >
            <span class="ss__no" aria-hidden="true">
              <template v-if="sitting.sitting_no">{{ number(sitting.sitting_no) }}</template>
              <i
                v-else
                :class="sitting.status === 'rescheduled' ? 'bi bi-arrow-left-right' : 'bi bi-x-lg'"
              ></i>
            </span>
            <div class="ss__body">
              <p class="ss__when">
                <strong>{{ sayDate(sitting.date) }}</strong>
                <span dir="ltr">{{ sitting.start }}–{{ sitting.end }}</span>
              </p>
              <p class="ss__where">
                <span v-if="sitting.room"
                  ><i class="bi bi-door-open" aria-hidden="true"></i
                  >{{ roomName(sitting.room, locale) }}</span
                >
                <span>{{ t(`${KEY}.section.week`, { no: number(sitting.week_no) }) }}</span>
              </p>
              <p v-if="note(sitting)" class="ss__note" :class="`is-${note(sitting).tone}`">
                <i :class="note(sitting).icon" aria-hidden="true"></i>
                {{ note(sitting).text }}
              </p>
              <p v-if="sitting.topic" class="ss__topic">
                <i class="bi bi-journal-text" aria-hidden="true"></i>
                {{ localText(sitting.topic, 'title') }}
              </p>
            </div>
          </button>
        </li>
      </ol>
    </template>
  </div>
</template>

<script setup>
/**
 * A section's sittings across its term (Phase 6, step 9), in order: each
 * numbered among those held, its date, time and room, the syllabus' topic
 * for its week, and what changed it. The sitting it was opened from is
 * marked and brought into view; choosing one opens it.
 */
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { changeNote, KEY, roomName } from '@/features/class-sessions/lib/sittings'
import { number, sayDate } from '@/lib/formats'
import { localText } from '@/lib/names'

const props = defineProps({
  /** { section, sittings } as `classSessionsService.section` reads them. */
  data: { type: Object, default: null },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  /** The sitting it was opened from. */
  focus: { type: String, default: '' },
  today: { type: String, default: '' },
})

defineEmits(['pick'])

const { t, locale } = useI18n()
const focused = ref(null)

const figures = computed(() => {
  const list = props.data?.sittings ?? []
  // A sitting moved to another date counts once, where it is held.
  const held = list.filter((item) => item.status === 'scheduled')
  return [
    { key: 'held', value: held.filter((item) => item.date < props.today).length },
    { key: 'upcoming', value: held.filter((item) => item.date >= props.today).length },
    { key: 'cancelled', value: list.filter((item) => item.status === 'cancelled').length },
    { key: 'makeups', value: list.filter((item) => item.kind === 'makeup').length },
  ]
})

watch(
  () => props.data,
  async () => {
    await nextTick()
    focused.value?.scrollIntoView?.({ block: 'center' })
  },
)

/** The sitting it was opened from, to bring into view. */
function markFocus(el, sitting) {
  if (el && sitting.id === props.focus) focused.value = el
}

function note(sitting) {
  return changeNote(sitting, t, locale.value)
}
</script>

<style scoped>
.ss {
  display: grid;
  gap: 14px;
}

.ss__wait {
  display: grid;
  gap: 8px;
}

.ss__block {
  height: 64px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 0%,
    var(--ot-surface-2) 50%,
    var(--ot-surface-3) 100%
  );
  background-size: 200% 100%;
  animation: ot-shimmer 1.2s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * 80ms);
}

.ss__error {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 12px 14px;
  border-radius: var(--ot-r-md);
  background: #fff1f2;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #be123c;
}

.ss__figures {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 8px;
  margin: 0;
}

.ss__figure {
  display: grid;
  gap: 2px;
  padding: 10px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.ss__figure dt {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.ss__figure dd {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.ss__figure.is-cancelled dd {
  color: #be123c;
}

.ss__figure.is-makeups dd {
  color: #6d28d9;
}

.ss__list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ss__item {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.ss__item:hover {
  border-color: var(--ot-brand-300);
}

.ss__open {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  width: 100%;
  padding: 10px 12px;
  border: 0;
  border-radius: inherit;
  background: transparent;
  font: inherit;
  color: inherit;
  text-align: start;
  cursor: pointer;
}

.ss__open:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ss__item.is-past {
  background: var(--ot-surface-2);
}

.ss__item.is-focus {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.ss__no {
  display: grid;
  flex: none;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: var(--ot-brand-100);
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-brand-700);
  font-variant-numeric: tabular-nums;
}

.ss__item.is-cancelled .ss__no {
  background: #fff1f2;
  color: #be123c;
}

.ss__item.is-makeup .ss__no {
  background: #f5f3ff;
  color: #6d28d9;
}

.ss__item.is-away .ss__no,
.ss__item.is-moved .ss__no {
  background: #ecfeff;
  color: #0e7490;
}

.ss__item.is-away .ss__when strong {
  text-decoration: line-through;
  text-decoration-color: color-mix(in srgb, #0e7490 60%, transparent);
}

.ss__body {
  display: grid;
  flex: 1;
  gap: 3px;
  min-width: 0;
}

.ss__body p {
  margin: 0;
}

.ss__when {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 10px;
  font-size: var(--ot-t-sm);
}

.ss__when span {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.ss__where {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.ss__where span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.ss__note {
  display: inline-flex;
  align-items: center;
  justify-self: start;
  gap: 6px;
  padding: 1px 9px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.ss__note.is-bad {
  background: #fff1f2;
  color: #be123c;
}

.ss__note.is-makeup {
  background: #f5f3ff;
  color: #6d28d9;
}

.ss__note.is-moved {
  background: #ecfeff;
  color: #0e7490;
}

.ss__topic {
  display: inline-flex;
  align-items: baseline;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-soft, var(--ot-text-muted));
}

@media (max-width: 520px) {
  .ss__figures {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (prefers-reduced-motion: reduce) {
  .ss__block {
    animation: none;
  }
}
</style>
