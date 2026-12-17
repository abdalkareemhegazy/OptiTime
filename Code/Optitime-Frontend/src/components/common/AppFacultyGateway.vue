<template>
  <section class="gate" :aria-label="title">
    <header class="gate__head">
      <div class="gate__lead">
        <h2 class="gate__title">{{ title }}</h2>
        <p class="gate__sub">{{ subtitle }}</p>
      </div>
      <button v-if="showAll" type="button" class="gate__all" @click="emit('select', ALL_FACULTIES)">
        <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
        {{ allLabel }}
        <span class="gate__allCount">{{ number(total) }}</span>
      </button>
    </header>

    <ul class="gate__grid">
      <li v-for="(group, index) in groups" :key="group.id" class="gate__cell">
        <button
          type="button"
          class="box"
          :class="{ 'is-shared': group.isShared, 'is-empty': group.empty }"
          :style="{ '--tint': group.color, '--delay': `${index * 70}ms` }"
          :disabled="group.empty"
          @click="emit('select', group.id)"
        >
          <span class="box__sheen" aria-hidden="true"></span>

          <span class="box__crest" aria-hidden="true">
            <i :class="group.isShared ? sharedIcon : icon"></i>
          </span>

          <span class="box__body">
            <span class="box__name">{{ group.name }}</span>
            <span class="box__meta">
              <b class="box__count">{{ number(group.count) }}</b>
              <span class="box__unit">{{ unit }}</span>
            </span>
            <span v-if="extraLabel && group.extra > 0" class="box__extra">
              {{ extraLabel }}: <b>{{ number(group.extra) }}</b>
            </span>
            <span v-else-if="group.empty" class="box__extra box__extra--muted">
              {{ emptyLabel }}
            </span>
          </span>

          <span class="box__go" aria-hidden="true">
            <i class="bi" :class="isRtl ? 'bi-arrow-left' : 'bi-arrow-right'"></i>
          </span>
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { ALL_FACULTIES } from '@/lib/facultyGroups'
/**
 * "Which college?" as the first thing a directory asks.
 *
 * One box per faculty and, when something belongs to none, one shared box. The
 * boxes are buttons rather than links because the list they open is the same
 * page in a different state, and an empty one is disabled rather than hidden so
 * a college that owns nothing yet is still visibly a college.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { number } from '@/lib/formats'

const props = defineProps({
  groups: { type: Array, default: () => [] },
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  unit: { type: String, default: '' },
  extraLabel: { type: String, default: '' },
  emptyLabel: { type: String, default: '' },
  allLabel: { type: String, default: '' },
  showAll: { type: Boolean, default: true },
  icon: { type: String, default: 'bi bi-buildings' },
  sharedIcon: { type: String, default: 'bi bi-share' },
})

const emit = defineEmits(['select'])

const { locale } = useI18n()
const isRtl = computed(() => locale.value === 'ar')
const total = computed(() => props.groups.reduce((sum, group) => sum + (group.count || 0), 0))
</script>

<style scoped>
.gate {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-5, 20px);
}

.gate__head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: var(--ot-s-3, 12px);
}

.gate__lead {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.25rem;
}

.gate__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text, #14162e);
}

.gate__sub {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted, #5b6081);
  overflow-wrap: anywhere;
}

.gate__all {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  padding: 0.5rem 0.9rem;
  border: 1px solid var(--ot-border, #e7e9f6);
  border-radius: var(--ot-r-pill, 999px);
  background: var(--ot-surface, #fff);
  color: var(--ot-text-muted, #5b6081);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  cursor: pointer;
  transition:
    color 0.18s ease,
    border-color 0.18s ease,
    box-shadow 0.18s ease;
}

.gate__all:hover {
  color: var(--ot-brand-600, #5a43f0);
  border-color: var(--ot-brand-300, #a1a5ff);
  box-shadow: var(--ot-shadow-sm);
}

.gate__allCount {
  padding: 0.05rem 0.45rem;
  border-radius: var(--ot-r-pill, 999px);
  background: var(--ot-surface-3, #f2f4fd);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.gate__grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr));
  gap: var(--ot-s-4, 16px);
  margin: 0;
  padding: 0;
  list-style: none;
}

.gate__cell {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  min-width: 0;
}

/* ---- One college ------------------------------------------------------ */

.box {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--ot-s-4, 16px);
  inline-size: 100%;
  padding: var(--ot-s-5, 20px);
  border: 1px solid var(--ot-border, #e7e9f6);
  border-radius: var(--ot-r-lg, 22px);
  background: var(--ot-surface, #fff);
  color: inherit;
  font: inherit;
  text-align: start;
  cursor: pointer;
  box-shadow: var(--ot-shadow-sm);
  animation: boxIn 0.5s var(--ot-ease-spring, cubic-bezier(0.34, 1.56, 0.64, 1)) backwards;
  animation-delay: var(--delay, 0ms);
  transition:
    transform 0.22s var(--ot-ease-spring, cubic-bezier(0.34, 1.56, 0.64, 1)),
    box-shadow 0.22s ease,
    border-color 0.22s ease;
}

@keyframes boxIn {
  from {
    opacity: 0;
    transform: translateY(14px) scale(0.97);
  }
}

.box:hover:not(:disabled),
.box:focus-visible {
  transform: translateY(-4px);
  border-color: color-mix(in srgb, var(--tint) 42%, var(--ot-border, #e7e9f6));
  box-shadow: var(--ot-shadow-lg);
  outline: none;
}

.box:disabled {
  cursor: not-allowed;
  opacity: 0.62;
}

/* A slow band of light, so the boxes feel alive without moving anything. */
.box__sheen {
  position: absolute;
  inset-block: 0;
  inset-inline-start: -60%;
  inline-size: 55%;
  z-index: -1;
  background: linear-gradient(
    100deg,
    transparent,
    color-mix(in srgb, var(--tint) 12%, transparent),
    transparent
  );
  transform: skewX(-14deg);
  transition: inset-inline-start 0.7s ease;
}

.box:hover:not(:disabled) .box__sheen {
  inset-inline-start: 110%;
}

.box__crest {
  display: grid;
  place-items: center;
  inline-size: 3.15rem;
  block-size: 3.15rem;
  border-radius: var(--ot-r-md, 16px);
  background:
    linear-gradient(
      145deg,
      color-mix(in srgb, var(--tint) 17%, transparent),
      color-mix(in srgb, var(--tint) 6%, transparent)
    ),
    var(--ot-surface-2, #fafbff);
  border: 1px solid color-mix(in srgb, var(--tint) 24%, transparent);
  color: var(--tint);
  font-size: var(--ot-t-lg);
  transition: transform 0.35s var(--ot-ease-spring, cubic-bezier(0.34, 1.56, 0.64, 1));
}

.box:hover:not(:disabled) .box__crest {
  transform: rotate(-6deg) scale(1.06);
}

.box__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.2rem;
  min-width: 0;
}

.box__name {
  font-size: var(--ot-t-base);
  font-weight: 600;
  color: var(--ot-text, #14162e);
  overflow-wrap: anywhere;
}

.box__meta {
  display: flex;
  align-items: baseline;
  gap: 0.35rem;
}

.box__count {
  font-size: var(--ot-t-xl);
  font-weight: 700;
  line-height: 1.1;
  color: var(--tint);
  font-variant-numeric: tabular-nums;
}

.box__unit {
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted, #5b6081);
}

.box__extra {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted, #5b6081);
  overflow-wrap: anywhere;
}

.box__extra--muted {
  color: var(--ot-text-faint, #9298b8);
}

.box__go {
  display: grid;
  place-items: center;
  inline-size: 2rem;
  block-size: 2rem;
  border-radius: var(--ot-r-pill, 999px);
  background: var(--ot-surface-3, #f2f4fd);
  color: var(--ot-text-muted, #5b6081);
  font-size: var(--ot-t-sm);
  transition:
    transform 0.22s ease,
    background 0.22s ease,
    color 0.22s ease;
}

.box:hover:not(:disabled) .box__go {
  background: color-mix(in srgb, var(--tint) 16%, transparent);
  color: var(--tint);
  transform: translateX(var(--nudge, 3px));
}

html[dir='rtl'] .box:hover:not(:disabled) .box__go {
  --nudge: -3px;
}

.box.is-shared .box__crest {
  border-style: dashed;
}

@media (prefers-reduced-motion: reduce) {
  .box,
  .box__crest,
  .box__go,
  .box__sheen {
    animation: none;
    transition: none;
  }

  .box:hover:not(:disabled) {
    transform: none;
  }
}
</style>
