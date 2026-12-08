<template>
  <header class="sh" :class="`sh--${tone}`">
    <div class="sh__cover" aria-hidden="true">
      <span class="sh__orb sh__orb--a"></span>
      <span class="sh__orb sh__orb--b"></span>
      <span class="sh__grid"></span>
    </div>

    <div class="sh__body">
      <!-- A small object standing in three dimensions, one per screen. -->
      <div class="sh__rig" aria-hidden="true">
        <div class="sh__rig-inner">
          <span class="sh__slab sh__slab--a"></span>
          <span class="sh__slab sh__slab--b"></span>
          <span class="sh__slab sh__slab--c">
            <i :class="icon"></i>
          </span>
        </div>
      </div>

      <div class="sh__text">
        <p v-if="eyebrow" class="sh__eyebrow">{{ eyebrow }}</p>
        <h1 class="sh__title">{{ title }}</h1>
        <p v-if="subtitle" class="sh__subtitle">{{ subtitle }}</p>
      </div>

      <div v-if="$slots.actions" class="sh__actions">
        <slot name="actions" />
      </div>
    </div>

    <dl v-if="stats.length" class="sh__stats" :style="{ '--cols': Math.min(stats.length, 4) }">
      <div v-for="(stat, index) in stats" :key="stat.key" class="stat" :style="{ '--s': index }">
        <dt class="stat__label">
          <i v-if="stat.icon" :class="stat.icon" aria-hidden="true"></i>
          {{ stat.label }}
        </dt>
        <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
          <AppCountUp
            v-if="typeof stat.value === 'number'"
            :delay="index * 80"
            :value="stat.value"
          />
          <span v-else class="stat__text">{{ stat.value }}</span>
          <small v-if="stat.note">{{ stat.note }}</small>
        </dd>
      </div>
    </dl>
  </header>
</template>

<script setup>
import AppCountUp from '@/components/common/AppCountUp.vue'

defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
  eyebrow: { type: String, default: '' },
  icon: { type: String, default: 'bi bi-cpu' },
  /** violet | cyan | emerald | amber | rose */
  tone: { type: String, default: 'violet' },
  /** @type {{ key: string, label: string, value: number|string, icon?: string, note?: string, tone?: 'warn'|'bad'|'good' }[]} */
  stats: { type: Array, default: () => [] },
})
</script>

<style scoped>
.sh {
  --sh-a: #eef0ff;
  --sh-b: #dfe2ff;
  --sh-c: #c3c8ff;
  --sh-ink: #2b1f73;
  --sh-ink-soft: #4a32cf;
  --sh-line: #4a32cf;
  --sh-glow: rgba(90, 67, 240, 0.24);
  --sh-slab-1: linear-gradient(135deg, #c3c8ff, #837dfc);
  --sh-slab-2: linear-gradient(135deg, #dfe2ff, #a855f7);
  --sh-slab-3: linear-gradient(135deg, #a1a5ff, #5a43f0);

  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, var(--sh-a), var(--sh-b) 55%, var(--sh-c));
  box-shadow: var(--ot-shadow-sm);
  animation: sh-in 700ms var(--ot-ease-out) both;
}

.sh--cyan {
  --sh-a: #ecfeff;
  --sh-b: #cffafe;
  --sh-c: #a5f3fc;
  --sh-ink: #083344;
  --sh-ink-soft: #0e7490;
  --sh-line: #0e7490;
  --sh-glow: rgba(8, 145, 178, 0.24);
  --sh-slab-1: linear-gradient(135deg, #a5f3fc, #22d3ee);
  --sh-slab-2: linear-gradient(135deg, #bae6fd, #38bdf8);
  --sh-slab-3: linear-gradient(135deg, #67e8f9, #0891b2);
}

.sh--emerald {
  --sh-a: #ecfdf5;
  --sh-b: #d1fae5;
  --sh-c: #a7f3d0;
  --sh-ink: #064e3b;
  --sh-ink-soft: #047857;
  --sh-line: #047857;
  --sh-glow: rgba(5, 150, 105, 0.24);
  --sh-slab-1: linear-gradient(135deg, #a7f3d0, #34d399);
  --sh-slab-2: linear-gradient(135deg, #bbf7d0, #22c55e);
  --sh-slab-3: linear-gradient(135deg, #6ee7b7, #059669);
}

.sh--amber {
  --sh-a: #fffbeb;
  --sh-b: #fef3c7;
  --sh-c: #fde68a;
  --sh-ink: #78350f;
  --sh-ink-soft: #b45309;
  --sh-line: #b45309;
  --sh-glow: rgba(217, 119, 6, 0.24);
  --sh-slab-1: linear-gradient(135deg, #fde68a, #fbbf24);
  --sh-slab-2: linear-gradient(135deg, #fed7aa, #fb923c);
  --sh-slab-3: linear-gradient(135deg, #fcd34d, #d97706);
}

.sh--rose {
  --sh-a: #fff1f2;
  --sh-b: #ffe4e6;
  --sh-c: #fecdd3;
  --sh-ink: #881337;
  --sh-ink-soft: #be123c;
  --sh-line: #be123c;
  --sh-glow: rgba(225, 29, 72, 0.22);
  --sh-slab-1: linear-gradient(135deg, #fecdd3, #fb7185);
  --sh-slab-2: linear-gradient(135deg, #fbcfe8, #f472b6);
  --sh-slab-3: linear-gradient(135deg, #fda4af, #e11d48);
}

@keyframes sh-in {
  from {
    opacity: 0;
    transform: translateY(14px);
  }
}

.sh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.sh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.sh__orb--a {
  inset-block-start: -120px;
  inset-inline-end: -50px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, var(--sh-glow), transparent 70%);
  animation: drift 14s var(--ot-ease-in-out, ease-in-out) infinite;
}

.sh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 18%;
  width: 260px;
  height: 260px;
  background: radial-gradient(circle at 60% 40%, rgba(37, 99, 235, 0.12), transparent 70%);
  animation: drift 18s var(--ot-ease-in-out, ease-in-out) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-20px, 14px, 0) scale(1.07);
  }
}

.sh__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, var(--sh-line) 9%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, var(--sh-line) 9%, transparent) 1px, transparent 1px);
  background-size: 28px 28px;
  mask-image: radial-gradient(circle at 88% 4%, #000, transparent 72%);
}

.sh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

.sh__rig {
  flex: none;
  width: 92px;
  height: 84px;
  perspective: 640px;
}

.sh__rig-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(56deg) rotateZ(-34deg);
  animation: rig-in 900ms var(--ot-ease-out) backwards;
}

@keyframes rig-in {
  from {
    opacity: 0;
    transform: rotateX(56deg) rotateZ(-34deg) translateZ(-40px);
  }
}

.sh__slab {
  position: absolute;
  inset: 0;
  margin: auto;
  display: grid;
  place-items: center;
  width: 66px;
  height: 66px;
  border-radius: 14px;
  box-shadow: 0 12px 22px var(--sh-glow);
}

.sh__slab--a {
  background: var(--sh-slab-1);
  transform: translateZ(2px);
  animation: slab-float 6s var(--ot-ease-in-out, ease-in-out) infinite;
}

.sh__slab--b {
  background: var(--sh-slab-2);
  transform: translateZ(14px);
  animation: slab-float 6s var(--ot-ease-in-out, ease-in-out) 0.5s infinite;
}

.sh__slab--c {
  background: var(--sh-slab-3);
  transform: translateZ(26px);
  animation: slab-float 6s var(--ot-ease-in-out, ease-in-out) 1s infinite;
}

.sh__slab--c i {
  font-size: 26px;
  color: rgba(255, 255, 255, 0.92);
  transform: rotateZ(34deg);
  filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.18));
}

@keyframes slab-float {
  50% {
    filter: brightness(1.12);
  }
}

.sh__text {
  flex: 1;
  min-width: 0;
}

.sh__eyebrow {
  margin: 0 0 4px;
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--sh-ink-soft);
}

.sh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  color: var(--sh-ink);
  letter-spacing: -0.01em;
}

.sh__subtitle {
  margin: 5px 0 0;
  max-width: 68ch;
  font-size: var(--ot-t-sm);
  color: var(--sh-ink-soft);
  line-height: 1.6;
}

.sh__actions {
  flex: none;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.sh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(var(--cols), minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, var(--sh-line) 14%, transparent);
  background: color-mix(in srgb, var(--sh-line) 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, var(--sh-a) 80%, transparent);
  animation: stat-in 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 70ms + 120ms);
}

@keyframes stat-in {
  from {
    opacity: 0;
    transform: translateY(7px);
  }
}

.stat__label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--sh-ink-soft);
}

.stat__label i {
  font-size: 11px;
}

.stat__value {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: var(--sh-ink);
  font-variant-numeric: tabular-nums;
}

.stat__text {
  font-size: var(--ot-t-md);
}

.stat__value--warn {
  color: #92400e;
}

.stat__value--bad {
  color: #be123c;
}

.stat__value--good {
  color: #047857;
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: var(--sh-ink-soft);
  opacity: 0.85;
}

@media (max-width: 900px) {
  .sh__body {
    flex-wrap: wrap;
  }

  .sh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .sh__body {
    padding: 18px;
  }

  .sh__rig {
    display: none;
  }

  .sh__actions {
    width: 100%;
  }

  .stat {
    padding: 11px 14px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sh,
  .sh__orb,
  .sh__slab,
  .stat {
    animation: none;
  }
}
</style>
