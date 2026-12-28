<template>
  <div class="ck" :class="{ 'is-compact': compact }" :aria-busy="running ? 'true' : 'false'">
    <div v-if="running && !checklist" class="ck__running" role="status">
      <span class="ck__spinner" aria-hidden="true"></span>
      {{ t(`${KEY}.check.running`) }}
    </div>

    <p v-else-if="!checklist" class="ck__never">
      <i class="bi bi-clipboard" aria-hidden="true"></i>
      {{ t(`${KEY}.check.never`) }}
    </p>

    <template v-else>
      <div class="ck__verdict" :class="checklist.ok ? 'is-ok' : 'is-bad'" role="status">
        <span class="ck__seal" aria-hidden="true">
          <i :class="checklist.ok ? 'bi bi-patch-check-fill' : 'bi bi-x-octagon-fill'"></i>
        </span>
        <div class="ck__verdict-text">
          <strong>{{ checklist.ok ? t(`${KEY}.check.passed`) : t(`${KEY}.check.failed`) }}</strong>
          <span v-if="checkedAt">{{ t(`${KEY}.check.checkedAt`, { when: checkedAt }) }}</span>
        </div>
        <span v-if="running" class="ck__spinner ck__spinner--small" aria-hidden="true"></span>
      </div>

      <p v-if="stale" class="ck__stale">
        <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
        {{ t(`${KEY}.check.stale`) }}
      </p>

      <ul class="ck__items">
        <li
          v-for="(item, index) in items"
          :key="item.key"
          class="ck__item"
          :class="item.ok ? 'is-ok' : item.blocking ? 'is-bad' : 'is-info'"
          :style="{ '--i': index }"
        >
          <span class="ck__mark" aria-hidden="true">
            <i
              :class="item.ok ? 'bi bi-check-lg' : item.blocking ? 'bi bi-x-lg' : 'bi bi-info-lg'"
            ></i>
          </span>
          <div class="ck__body">
            <p class="ck__title">
              <i :class="item.icon" aria-hidden="true"></i>
              {{ item.title }}
              <span v-if="!item.blocking" class="ck__tag">{{ t(`${KEY}.check.informative`) }}</span>
            </p>
            <p class="ck__result">{{ item.result }}</p>
            <ul v-if="item.reasons.length" class="ck__reasons">
              <li v-for="reason in item.reasons" :key="reason">{{ reason }}</li>
            </ul>
            <ul v-if="item.details.length" class="ck__details">
              <li v-for="(detail, at) in shownDetails(item)" :key="`${item.key}-${at}`">
                <span v-if="detail.kind" class="ck__kind">{{
                  t(`${KEY}.check.kinds.${detail.kind}`)
                }}</span>
                <bdi>{{ lectureLabel(detail, locale) }}</bdi>
                <template v-if="detail.other">
                  {{
                    t(`${KEY}.check.against`, {
                      lecture: lectureLabel(detail.other, locale),
                      version: versionLabel(detail.other.version),
                    })
                  }}
                </template>
              </li>
              <li v-if="item.details.length > DETAILS && !expanded[item.key]">
                <button type="button" class="ck__more" @click="expanded[item.key] = true">
                  {{ t(`${KEY}.check.more`, { count: item.details.length - DETAILS }) }}
                </button>
              </li>
            </ul>
            <p v-if="item.key === 'quality'" class="ck__quality">
              <span v-if="item.score !== null">{{
                t(`${KEY}.check.score`, { value: number(item.score, 0) })
              }}</span>
              <span v-else>{{ t(`${KEY}.check.scoreNone`) }}</span>
              <span v-if="item.minimum !== null">{{
                t(`${KEY}.check.minimum`, { value: number(item.minimum, 0) })
              }}</span>
              <span v-if="item.softConflicts">{{
                t(`${KEY}.check.softOpen`, { count: number(item.softConflicts, 0) })
              }}</span>
            </p>
          </div>
        </li>
      </ul>
    </template>
  </div>
</template>

<script setup>
/**
 * A version's checklist (Phase 6, step 5): the verdict, when it was run, and
 * each item with what it found — the rules broken by kind, the lectures out
 * of scope or clashing with another faculty's timetable, and the quality out
 * of 100 (Phase 6, step 8): for information, or held against the minimum set
 * for submitting.
 */
import { computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  describeItem,
  KEY,
  lectureLabel,
  versionLabel,
} from '@/features/schedule-versions/lib/versions'
import { numberFormat, shortDateTime } from '@/lib/formats'

const props = defineProps({
  /** { ok, items, checked_at? } as the server keeps it, or null before the first run. */
  checklist: { type: Object, default: null },
  /** The version changed after this was run. */
  stale: { type: Boolean, default: false },
  running: { type: Boolean, default: false },
  /** Tighter, for a dialog. */
  compact: { type: Boolean, default: false },
})

const { t, locale } = useI18n()

/** How many of an item's lectures are listed before "and N more". */
const DETAILS = 4
const expanded = reactive({})

const items = computed(() => (props.checklist?.items ?? []).map((item) => describeItem(item)))
const checkedAt = computed(() => shortDateTime(props.checklist?.checked_at))

function shownDetails(item) {
  return expanded[item.key] ? item.details : item.details.slice(0, DETAILS)
}

function number(value, digits = 2) {
  return numberFormat(locale.value, {
    maximumFractionDigits: digits,
  }).format(Number(value) || 0)
}
</script>

<style scoped>
.ck {
  display: grid;
  gap: 10px;
}

.ck__running,
.ck__never {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0;
  padding: 14px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.ck__spinner {
  width: 18px;
  height: 18px;
  border: 2px solid color-mix(in srgb, #7c3aed 25%, transparent);
  border-top-color: #7c3aed;
  border-radius: 50%;
  animation: ot-spin 0.8s linear infinite;
}

.ck__spinner--small {
  width: 14px;
  height: 14px;
  margin-inline-start: auto;
}

.ck__verdict {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  border-radius: var(--ot-r-md);
}

.ck__verdict.is-ok {
  background: color-mix(in srgb, var(--ot-emerald) 10%, var(--ot-surface));
  color: #065f46;
}

.ck__verdict.is-bad {
  background: color-mix(in srgb, #e11d48 8%, var(--ot-surface));
  color: #9f1239;
}

.ck__seal {
  flex: none;
  display: grid;
  place-items: center;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: color-mix(in srgb, currentColor 14%, transparent);
  font-size: 17px;
  animation: pop 420ms var(--ot-ease-spring) both;
}

@keyframes pop {
  from {
    transform: scale(0.6);
    opacity: 0;
  }
}

.ck__verdict-text {
  display: grid;
  gap: 2px;
  min-width: 0;
  font-size: var(--ot-t-sm);
}

.ck__verdict-text span {
  font-size: var(--ot-t-xs);
  opacity: 0.8;
}

.ck__stale {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-amber) 12%, var(--ot-surface));
  color: #92400e;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-base);
}

.ck__items {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ck__item {
  display: flex;
  align-items: flex-start;
  gap: 11px;
  padding: 11px 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  animation: ot-settle 380ms var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * 45ms);
}

.ck__item.is-bad {
  border-color: color-mix(in srgb, #e11d48 30%, transparent);
  background: color-mix(in srgb, #e11d48 4%, var(--ot-surface));
}

.ck__mark {
  flex: none;
  display: grid;
  place-items: center;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  font-size: 13px;
  font-weight: 700;
}

.ck__item.is-ok .ck__mark {
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.ck__item.is-bad .ck__mark {
  background: color-mix(in srgb, #e11d48 14%, transparent);
  color: #be123c;
}

.ck__item.is-info .ck__mark {
  background: color-mix(in srgb, #6366f1 14%, transparent);
  color: #4338ca;
}

.ck__body {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.ck__title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.ck__title i {
  color: var(--ot-text-faint);
}

.ck__tag {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.ck__result {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.ck__reasons,
.ck__details {
  display: grid;
  gap: 3px;
  margin: 2px 0 0;
  padding-inline-start: 16px;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text);
}

.ck__details {
  padding: 0;
  list-style: none;
}

.ck__details li {
  padding: 5px 9px;
  border-radius: 8px;
  background: var(--ot-surface-2);
  overflow-wrap: anywhere;
}

.ck__kind {
  display: inline-block;
  margin-inline-end: 6px;
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #e11d48 12%, transparent);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #be123c;
}

.ck__more {
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-weight: 600;
  color: #6d28d9;
  cursor: pointer;
}

.ck__more:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ck__quality {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 14px;
  margin: 2px 0 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #4338ca;
}

.ck.is-compact .ck__item {
  padding: 9px 10px;
}

@media (prefers-reduced-motion: reduce) {
  .ck__item,
  .ck__seal,
  .ck__spinner {
    animation: none;
  }
}
</style>
