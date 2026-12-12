<template>
  <ul class="bars">
    <li v-for="(row, index) in rows" :key="row.key" class="bar" :style="{ '--i': index }">
      <div class="bar__head">
        <span class="bar__label">
          <i v-if="row.icon" :class="row.icon" aria-hidden="true"></i>
          {{ row.label }}
        </span>
        <span class="bar__value">
          <AppCountUp :value="row.value" :delay="260 + index * 90" />
          <small v-if="row.suffix">{{ row.suffix }}</small>
        </span>
      </div>

      <div class="bar__track">
        <span
          class="bar__fill"
          :style="{
            '--pct': `${percent(row.value)}%`,
            '--tint': row.color || 'var(--ot-brand-500)',
          }"
        ></span>
      </div>

      <span v-if="row.note" class="bar__note">{{ row.note }}</span>
    </li>
  </ul>
</template>

<script setup>
import { computed } from 'vue'
import AppCountUp from '@/components/common/AppCountUp.vue'

const props = defineProps({
  /** [{ key, label, value, color?, icon?, suffix?, note? }] */
  rows: { type: Array, default: () => [] },
})

const max = computed(() => Math.max(1, ...props.rows.map((r) => Number(r.value) || 0)))

function percent(value) {
  return Math.round(((Number(value) || 0) / max.value) * 100)
}
</script>

<style scoped>
.bars {
  display: grid;
  gap: var(--ot-s-4);
  margin: 0;
  padding: 0;
  list-style: none;
}

.bar {
  animation: bar-in 620ms var(--ot-ease-out) both calc(140ms + var(--i) * 90ms);
}

@keyframes bar-in {
  0% {
    opacity: 0;
    transform: translateY(10px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

.bar__head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: var(--ot-s-3);
  margin-bottom: 7px;
}

.bar__label {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  min-width: 0;
}

.bar__label i {
  color: var(--ot-text-faint);
  font-size: 13px;
}

.bar__value {
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
  white-space: nowrap;
}

.bar__value small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  margin-inline-start: 4px;
}

.bar__track {
  height: 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.bar__fill {
  display: block;
  height: 100%;
  width: var(--pct);
  border-radius: inherit;
  background: linear-gradient(90deg, var(--tint), color-mix(in srgb, var(--tint) 55%, #ffffff));
  transform-origin: left center;
  animation: bar-grow 1000ms var(--ot-ease-out) both calc(260ms + var(--i) * 90ms);
}

html[dir='rtl'] .bar__fill {
  transform-origin: right center;
}

@keyframes bar-grow {
  0% {
    transform: scaleX(0);
  }
  100% {
    transform: scaleX(1);
  }
}

.bar__note {
  display: block;
  margin-top: 5px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

@media (prefers-reduced-motion: reduce) {
  .bar,
  .bar__fill {
    animation: none;
  }
}
</style>
