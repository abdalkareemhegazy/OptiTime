<template>
  <div class="vh">
    <div v-if="loading && !history.length" class="vh__wait" aria-busy="true">
      <span v-for="n in 3" :key="n" :style="{ '--i': n }"></span>
    </div>

    <p v-else-if="!history.length" class="vh__empty">{{ t(`${KEY}.history.empty`) }}</p>

    <ol v-else class="vh__list">
      <li
        v-for="(step, index) in history"
        :key="step.id"
        class="vh__step"
        :class="`is-${step.action}`"
        :style="{ '--i': index }"
      >
        <span class="vh__dot" aria-hidden="true">
          <i :class="HISTORY_ICONS[step.action] || 'bi bi-dot'"></i>
        </span>
        <div class="vh__body">
          <p class="vh__head">
            <strong>{{ actionName(step.action) }}</strong>
            <span>{{ shortDateTime(step.at) }}</span>
          </p>
          <p class="vh__actor">
            <i class="bi bi-person" aria-hidden="true"></i>
            {{ localName(step.actor) || t(`${KEY}.history.system`) }}
          </p>
          <p v-if="step.meta?.from" class="vh__meta">
            {{ t(`${KEY}.history.from`, { name: versionTitle(step.meta.from) }) }}
          </p>
          <p v-if="step.meta?.replaced_by" class="vh__meta">
            {{ t(`${KEY}.history.replacedBy`, { name: versionTitle(step.meta.replaced_by) }) }}
          </p>
          <p v-if="step.meta?.replaced?.length" class="vh__meta">
            {{ t(`${KEY}.history.replaced`) }}
          </p>
          <p v-if="carried(step)" class="vh__meta is-carried">
            <i class="bi bi-box-arrow-in-down" aria-hidden="true"></i>
            {{ t(`${KEY}.history.carried`, carried(step)) }}
          </p>
          <blockquote v-if="step.note" class="vh__note">{{ step.note }}</blockquote>
        </div>
      </li>
    </ol>
  </div>
</template>

<script setup>
/**
 * What happened to a version, newest first (Phase 6, step 5): made or
 * copied, submitted, withdrawn, returned, approved, published, archived —
 * who did it, when, with their note, and what a publication carried over.
 */
import { useI18n } from 'vue-i18n'
import { HISTORY_ICONS, KEY, versionTitle } from '@/features/schedule-versions/lib/versions'
import { localName } from '@/lib/names'
import { shortDateTime } from '@/lib/formats'

defineProps({
  history: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
})

const { t, te } = useI18n()

function actionName(action) {
  const key = `${KEY}.history.actions.${action}`
  return te(key) ? t(key) : action
}

/** What a publication brought over from the version it replaced, when anything. */
function carried(step) {
  const records = Number(step.meta?.carried?.records) || 0
  return records ? { records } : null
}
</script>

<style scoped>
.vh__wait {
  display: grid;
  gap: 10px;
}

.vh__wait span {
  height: 58px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 25%,
    color-mix(in srgb, var(--ot-surface-3) 55%, #fff) 37%,
    var(--ot-surface-3) 63%
  );
  background-size: 400% 100%;
  animation: ot-sweep 1.5s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

.vh__empty {
  margin: 0;
  padding: 18px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-sm);
  text-align: center;
  color: var(--ot-text-faint);
}

.vh__list {
  position: relative;
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.vh__step {
  position: relative;
  display: flex;
  gap: 12px;
  padding-bottom: 14px;
  animation: ot-settle 420ms var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * 60ms);
}

/* The line that joins one step to the next. */
.vh__step:not(:last-child)::before {
  content: '';
  position: absolute;
  inset-block: 34px 0;
  inset-inline-start: 15px;
  width: 2px;
  border-radius: 2px;
  background: var(--ot-border);
}

.vh__dot {
  position: relative;
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 14px;
}

.vh__step.is-submitted .vh__dot {
  background: color-mix(in srgb, var(--ot-amber) 18%, var(--ot-surface));
  color: #b45309;
}

.vh__step.is-returned .vh__dot {
  background: color-mix(in srgb, #e11d48 13%, var(--ot-surface));
  color: #be123c;
}

.vh__step.is-approved .vh__dot {
  background: color-mix(in srgb, #0d9488 15%, var(--ot-surface));
  color: #0f766e;
}

.vh__step.is-published .vh__dot {
  background: linear-gradient(135deg, #34d399, #059669);
  color: #fff;
  box-shadow: 0 6px 16px -8px rgba(5, 150, 105, 0.8);
}

.vh__step.is-created .vh__dot,
.vh__step.is-cloned .vh__dot {
  background: color-mix(in srgb, #6366f1 13%, var(--ot-surface));
  color: #4338ca;
}

.vh__body {
  display: grid;
  gap: 3px;
  min-width: 0;
  padding-top: 4px;
}

.vh__head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 10px;
  margin: 0;
  font-size: var(--ot-t-sm);
}

.vh__head strong {
  font-weight: 600;
  color: var(--ot-text);
}

.vh__head span {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.vh__actor,
.vh__meta {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  overflow-wrap: anywhere;
}

.vh__meta.is-carried {
  color: #047857;
  font-weight: 600;
}

.vh__note {
  margin: 4px 0 0;
  padding: 8px 11px;
  border-inline-start: 3px solid color-mix(in srgb, #7c3aed 45%, transparent);
  border-radius: 0 8px 8px 0;
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

html[dir='rtl'] .vh__note {
  border-radius: 8px 0 0 8px;
}

@media (prefers-reduced-motion: reduce) {
  .vh__wait span,
  .vh__step {
    animation: none;
  }
}
</style>
