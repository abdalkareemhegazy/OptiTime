<template>
  <div class="stock" :class="`is-${state}`">
    <div class="stock__numbers">
      <span class="stock__deployed">
        {{ t(`${KEY}.deployed`, { count: format(Math.min(roomsCount, quantity)) }) }}
      </span>
      <span class="stock__of">{{ t(`${KEY}.ofUnits`, { total: format(quantity) }) }}</span>
    </div>

    <!-- One pip per unit while the stock is small enough to count at a glance. -->
    <div
      v-if="quantity > 0 && quantity <= PIP_LIMIT"
      class="stock__pips"
      role="img"
      :aria-label="label"
    >
      <span
        v-for="pip in quantity"
        :key="pip"
        class="pip"
        :class="{ 'is-out': pip <= roomsCount }"
        :style="{ '--p': pip }"
      ></span>
    </div>

    <div v-else class="stock__track" role="img" :aria-label="label">
      <span class="stock__fill" :style="{ '--w': `${Math.round(ratio * 100)}%` }"></span>
    </div>

    <p class="stock__note">
      <i :class="icon" aria-hidden="true"></i>
      {{ note }}
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.resourcesManagement.stock'
/** Above this many units, pips stop being readable and a bar is clearer. */
const PIP_LIMIT = 12

const STATE_ICONS = {
  full: 'bi bi-check2-circle',
  spare: 'bi bi-box-seam',
  idle: 'bi bi-inboxes',
  down: 'bi bi-tools',
  retired: 'bi bi-slash-circle',
}

const props = defineProps({
  quantity: { type: Number, default: 0 },
  roomsCount: { type: Number, default: 0 },
  spare: { type: Number, default: 0 },
  overDeployed: { type: Number, default: 0 },
  state: { type: String, default: 'idle' },
})

const { t, locale } = useI18n()

function format(value) {
  return new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US').format(
    Number(value) || 0,
  )
}

const ratio = computed(() =>
  props.quantity > 0 ? Math.min(1, props.roomsCount / props.quantity) : 0,
)

const icon = computed(() =>
  props.overDeployed > 0 ? 'bi bi-exclamation-triangle-fill' : STATE_ICONS[props.state],
)

const note = computed(() => {
  if (props.overDeployed > 0) {
    return t(`${KEY}.states.over`, { count: format(props.overDeployed) })
  }
  if (props.state === 'spare') return t(`${KEY}.states.spare`, { count: format(props.spare) })
  return t(`${KEY}.states.${props.state}`)
})

const label = computed(() =>
  t(`${KEY}.aria`, { out: format(props.roomsCount), total: format(props.quantity) }),
)
</script>

<style scoped>
.stock {
  --tone: var(--ot-violet, #7c3aed);
  display: grid;
  gap: 5px;
  min-width: 0;
}

.stock.is-full {
  --tone: var(--ot-emerald);
}

.stock.is-spare {
  --tone: var(--ot-violet, #7c3aed);
}

.stock.is-idle {
  --tone: var(--ot-cyan);
}

.stock.is-down {
  --tone: var(--ot-amber);
}

.stock.is-retired {
  --tone: var(--ot-text-faint);
}

.stock__numbers {
  display: flex;
  align-items: baseline;
  gap: 5px;
  font-variant-numeric: tabular-nums;
}

.stock__deployed {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.stock__of {
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

/* ---- Pips: one per unit ----------------------------------------------------- */

.stock__pips {
  display: flex;
  flex-wrap: wrap;
  gap: 3px;
}

.pip {
  width: 11px;
  height: 8px;
  border-radius: 2px;
  background: color-mix(in srgb, var(--tone) 18%, var(--ot-surface-3));
  animation: pip-in 320ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--p) * 28ms);
}

.pip.is-out {
  background: var(--tone);
}

@keyframes pip-in {
  from {
    opacity: 0;
    transform: scaleY(0.4);
  }
}

/* ---- Bar: for a stock too large to count ------------------------------------- */

.stock__track {
  position: relative;
  height: 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 15%, var(--ot-surface-3));
  overflow: hidden;
}

.stock__fill {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: var(--w);
  border-radius: inherit;
  background: linear-gradient(90deg, color-mix(in srgb, var(--tone) 60%, #fff), var(--tone));
  transition: width var(--ot-d-slow) var(--ot-ease-out);
  animation: fill 850ms var(--ot-ease-out) backwards;
}

@keyframes fill {
  from {
    width: 0;
  }
}

.stock__note {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 0.68rem;
  font-weight: 700;
  color: color-mix(in srgb, var(--tone) 78%, #000);
}

.stock.is-retired .stock__note {
  color: var(--ot-text-faint);
}

.stock__note i {
  font-size: 10px;
}

@media (prefers-reduced-motion: reduce) {
  .pip,
  .stock__fill {
    animation: none;
  }
}
</style>
