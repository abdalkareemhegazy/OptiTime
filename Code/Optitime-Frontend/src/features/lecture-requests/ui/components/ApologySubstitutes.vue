<template>
  <section class="aps" :class="{ 'is-compact': compact }" :aria-label="t(`${KEY}.subs.title`)">
    <p v-if="state?.loading && !data" class="aps__note">
      <i class="bi bi-arrow-repeat aps__spin" aria-hidden="true"></i>
      {{ t(`${KEY}.subs.loading`) }}
    </p>

    <p v-else-if="state?.error && !data" class="aps__note is-error">
      <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
      {{ t(`${KEY}.subs.error`) }}
      <button type="button" class="aps__link" @click="$emit('retry')">
        {{ t(`${KEY}.subs.retry`) }}
      </button>
    </p>

    <p v-else-if="data?.locked" class="aps__note">
      <i class="bi bi-lock" aria-hidden="true"></i>
      {{ t(`${KEY}.subs.locked.${data.locked}`) }}
    </p>

    <p v-else-if="data && !candidates.length" class="aps__note is-none">
      <i class="bi bi-person-x" aria-hidden="true"></i>
      {{ t(`${KEY}.subs.none`) }}
    </p>

    <template v-else-if="data">
      <header class="aps__head">
        <span class="aps__title">
          <i class="bi bi-people" aria-hidden="true"></i>
          {{ t(`${KEY}.subs.count`, { n: number(candidates.length) }) }}
        </span>
        <span v-if="!compact" class="aps__hint">{{ t(`${KEY}.subs.hint`) }}</span>
      </header>
      <ol class="aps__list">
        <li
          v-for="(candidate, index) in shown"
          :key="candidate.instructor.id"
          class="cnd"
          :class="{ 'is-best': index === 0 }"
          :style="{ '--i': index }"
        >
          <span class="cnd__score" :class="`is-${band(candidate.score)}`" aria-hidden="true">
            {{ candidate.score }}
          </span>
          <span class="cnd__body">
            <span class="cnd__name">
              {{ localName(candidate.instructor) }}
              <small v-if="index === 0" class="cnd__best">
                <i class="bi bi-star-fill" aria-hidden="true"></i>{{ t(`${KEY}.subs.best`) }}
              </small>
            </span>
            <span class="cnd__why">
              <span
                v-for="(reason, r) in candidate.reasons.slice(0, compact ? 2 : 4)"
                :key="`r${r}`"
                class="is-good"
                >{{ itemText(reason, 'reasons', t, te, locale) }}</span
              >
              <span v-for="(warning, w) in candidate.warnings" :key="`w${w}`" class="is-warn">
                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i
                >{{ itemText(warning, 'warnings', t, te, locale) }}
              </span>
            </span>
          </span>
          <button
            v-if="canAssign"
            type="button"
            class="cnd__assign"
            :disabled="Boolean(assigning)"
            :aria-label="t(`${KEY}.subs.assignWho`, { name: localName(candidate.instructor) })"
            @click="$emit('assign', candidate.instructor.id, localName(candidate.instructor))"
          >
            <i
              :class="
                assigning === `${requestId}:${candidate.instructor.id}`
                  ? 'bi bi-hourglass-split'
                  : 'bi bi-person-check'
              "
              aria-hidden="true"
            ></i>
            {{
              assigning === `${requestId}:${candidate.instructor.id}`
                ? t(`${KEY}.subs.assigning`)
                : t(`${KEY}.subs.assign`)
            }}
          </button>
        </li>
      </ol>
      <button
        v-if="compact && candidates.length > shown.length"
        type="button"
        class="aps__link"
        @click="$emit('more')"
      >
        {{ t(`${KEY}.subs.more`, { n: number(candidates.length) }) }}
      </button>
    </template>
  </section>
</template>

<script setup>
/**
 * The teachers free to stand in for an apology's lecture, best first, with
 * why each fits and a button to assign them (Phase 6, step 9). Compact in a
 * request's row (the best three), whole in the decision dialog; or why there
 * are none to offer.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { itemText } from '@/features/substitutions/lib/substitutes'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'

const KEY = 'pages.coordinatorLectureRequests'

const props = defineProps({
  /** `{ loading, error, data }`, data being the server's offer. */
  state: { type: Object, default: null },
  requestId: { type: String, default: '' },
  compact: { type: Boolean, default: false },
  canAssign: { type: Boolean, default: false },
  /** "request:teacher" being assigned. */
  assigning: { type: String, default: '' },
})

defineEmits(['assign', 'more', 'retry'])
const { t, te, locale } = useI18n()

const data = computed(() => props.state?.data ?? null)
const candidates = computed(() => data.value?.candidates ?? [])
const shown = computed(() => (props.compact ? candidates.value.slice(0, 3) : candidates.value))

function band(score) {
  if (score >= 75) return 'high'
  if (score >= 50) return 'mid'
  return 'low'
}
</script>

<style scoped>
.aps {
  display: grid;
  gap: 8px;
  padding: 10px 12px;
  border: 1px solid color-mix(in srgb, #059669 22%, var(--ot-border-soft));
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, #059669 5%, var(--ot-surface));
}

.aps.is-compact {
  padding: 8px 10px;
}

.aps__note {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.aps__note.is-none {
  color: #92400e;
}

.aps__note.is-error {
  color: #b91c1c;
}

.aps__spin {
  animation: ot-spin 0.9s linear infinite;
}

.aps__head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 4px 10px;
}

.aps__title {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: #047857;
}

.aps__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.aps__list {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.cnd {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px;
  padding: 7px 10px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  animation: ot-settle 0.3s var(--ot-ease) both;
  animation-delay: calc(var(--i) * 40ms);
}

.cnd.is-best {
  border-color: color-mix(in srgb, #059669 40%, var(--ot-border-soft));
}

.cnd__score {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border-radius: 50%;
  border: 3px solid var(--tone, #94a3b8);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  color: var(--ot-text);
}

.cnd__score.is-high {
  --tone: #059669;
}

.cnd__score.is-mid {
  --tone: #d97706;
}

.cnd__score.is-low {
  --tone: #94a3b8;
}

.cnd__body {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.cnd__name {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.cnd__best {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  background: #fef3c7;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #92400e;
}

.cnd__why {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.cnd__why span {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.cnd__why .is-good {
  background: color-mix(in srgb, #059669 10%, transparent);
  color: #047857;
}

.cnd__why .is-warn {
  background: color-mix(in srgb, #d97706 12%, transparent);
  color: #92400e;
}

.cnd__assign {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, #059669, #0d9488);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #fff;
  cursor: pointer;
  white-space: nowrap;
}

.cnd__assign:disabled {
  opacity: 0.6;
  cursor: progress;
}

.cnd__assign:focus-visible,
.aps__link:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.aps__link {
  justify-self: start;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #047857;
  text-decoration: underline;
  text-underline-offset: 3px;
  cursor: pointer;
}

@media (max-width: 520px) {
  .cnd {
    grid-template-columns: auto minmax(0, 1fr);
  }

  .cnd__assign {
    grid-column: 1 / -1;
    justify-self: stretch;
    justify-content: center;
  }
}

@media (prefers-reduced-motion: reduce) {
  .aps__spin,
  .cnd {
    animation: none;
  }
}
</style>
