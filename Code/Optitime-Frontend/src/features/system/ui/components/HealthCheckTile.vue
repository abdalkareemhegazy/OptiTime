<template>
  <article class="tile" :class="`tile--${check.status}`" :style="{ '--i': index }">
    <header class="tile__head">
      <span class="tile__icon" aria-hidden="true"
        ><i :class="ICONS[check.name] || 'bi bi-activity'"></i
      ></span>
      <h3 class="tile__name">{{ t(`${KEY}.${check.name}.title`) }}</h3>
      <span class="tile__pill">
        <span class="tile__dot" aria-hidden="true"></span>
        {{ t(`system.health.status.${check.status}`) }}
      </span>
    </header>

    <p class="tile__message">{{ message }}</p>

    <dl v-if="facts.length" class="tile__facts">
      <div v-for="fact in facts" :key="fact.key" class="tile__fact">
        <dt>{{ fact.label }}</dt>
        <dd :dir="fact.ltr ? 'ltr' : undefined">{{ fact.value }}</dd>
      </div>
    </dl>

    <footer class="tile__foot">
      <!-- The last day, one bar per status -->
      <div class="spark" :aria-label="t('system.health.history.label')" role="img">
        <span class="spark__bar spark__bar--ok" :style="{ flexGrow: history.ok || 0 }"></span>
        <span
          class="spark__bar spark__bar--warning"
          :style="{ flexGrow: history.warning || 0 }"
        ></span>
        <span
          class="spark__bar spark__bar--failed"
          :style="{ flexGrow: history.failed || 0 }"
        ></span>
        <span v-if="!total" class="spark__none">{{ t('system.health.history.none') }}</span>
      </div>
      <span class="tile__time">{{ t('system.health.took', { ms: check.duration_ms }) }}</span>
    </footer>
  </article>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatBytes, formatDateTime } from '@/lib/formatBytes'

const KEY = 'system.health.checks'

const ICONS = {
  database: 'bi bi-database',
  cache: 'bi bi-lightning-charge',
  storage: 'bi bi-hdd-stack',
  queue: 'bi bi-list-task',
  scheduler: 'bi bi-alarm',
  generation: 'bi bi-cpu',
  mail: 'bi bi-envelope-at',
  app: 'bi bi-app-indicator',
  backups: 'bi bi-cloud-arrow-up',
}

const props = defineProps({
  check: { type: Object, required: true },
  history: { type: Object, default: () => ({}) },
  index: { type: Number, default: 0 },
})

const { t, te, locale } = useI18n()

const params = computed(() => {
  const p = { ...(props.check.params ?? {}) }
  if (p.free_bytes !== undefined) p.free = formatBytes(p.free_bytes, locale.value)
  if (p.last_at) p.last = formatDateTime(p.last_at, locale.value)
  if (p.last_run_at) p.last = formatDateTime(p.last_run_at, locale.value)
  return p
})

const message = computed(() => {
  const key = `${KEY}.${props.check.name}.codes.${props.check.code}`
  return te(key) ? t(key, params.value) : t('system.health.unknownCode')
})

const total = computed(
  () => (props.history.ok || 0) + (props.history.warning || 0) + (props.history.failed || 0),
)

/** The numbers behind the verdict, labelled. */
const facts = computed(() => {
  const p = params.value
  const out = []
  const add = (key, value, ltr = false) => {
    if (value === null || value === undefined || value === '') return
    out.push({ key, label: t(`system.health.facts.${key}`), value, ltr })
  }
  switch (props.check.name) {
    case 'database':
      add('driver', p.driver, true)
      add('latency', t('system.health.units.ms', { n: p.latency_ms }))
      break
    case 'cache':
      add('driver', p.driver, true)
      break
    case 'storage':
      add('free', p.free)
      add(
        'freePercent',
        p.free_percent !== null && p.free_percent !== undefined ? `${p.free_percent}%` : '',
      )
      break
    case 'queue':
      add('driver', p.driver, true)
      add('failed24h', p.failed_24h)
      add('pending', p.pending)
      break
    case 'scheduler':
      add('lastRun', p.last)
      break
    case 'generation':
      add('stuck', p.stuck)
      add('waiting', p.waiting)
      break
    case 'mail':
      add('mailer', p.mailer, true)
      break
    case 'app':
      add('environment', p.environment, true)
      add('php', p.php, true)
      add('laravel', p.laravel, true)
      break
    case 'backups':
      add(
        'schedule',
        te(`system.settings.keys.backups_schedule.options.${p.schedule}`)
          ? t(`system.settings.keys.backups_schedule.options.${p.schedule}`)
          : p.schedule,
      )
      add('lastBackup', p.last)
      break
  }
  return out
})
</script>

<style scoped>
.tile {
  --tone: #047857;
  --tone-soft: rgba(16, 185, 129, 0.12);

  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 18px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xs);
  animation: tile-in 560ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 60ms + 80ms);
  transition:
    transform var(--ot-d-base) var(--ot-ease-out),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.tile:hover {
  transform: translateY(-2px);
  box-shadow: var(--ot-shadow-md);
}

.tile--warning {
  --tone: #b45309;
  --tone-soft: rgba(251, 191, 36, 0.16);
  border-color: color-mix(in srgb, #f59e0b 35%, var(--ot-border));
}

.tile--failed {
  --tone: #be123c;
  --tone-soft: rgba(251, 113, 133, 0.16);
  border-color: color-mix(in srgb, #fb7185 45%, var(--ot-border));
}

@keyframes tile-in {
  from {
    opacity: 0;
    transform: translateY(12px) scale(0.98);
  }
}

.tile__head {
  display: flex;
  align-items: center;
  gap: 10px;
}

.tile__icon {
  display: grid;
  place-items: center;
  flex: none;
  width: 34px;
  height: 34px;
  border-radius: 11px;
  background: var(--tone-soft);
  color: var(--tone);
  font-size: 16px;
}

.tile__name {
  flex: 1;
  min-width: 0;
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 800;
  color: var(--ot-text);
}

.tile__pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  background: var(--tone-soft);
  font-size: 0.7rem;
  font-weight: 800;
  color: var(--tone);
}

.tile__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--tone);
}

.tile--warning .tile__dot,
.tile--failed .tile__dot {
  animation: blink 1.6s var(--ot-ease) infinite;
}

@keyframes blink {
  50% {
    opacity: 0.3;
  }
}

.tile__message {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: 1.6;
  color: var(--ot-text-muted);
}

.tile__facts {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
  gap: 6px 14px;
  margin: 0;
}

.tile__fact dt {
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.tile__fact dd {
  margin: 1px 0 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.tile__foot {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-top: auto;
  padding-top: 10px;
  border-top: 1px solid var(--ot-border-soft);
}

.spark {
  position: relative;
  display: flex;
  flex: 1;
  gap: 2px;
  height: 6px;
  overflow: hidden;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
}

.spark__bar {
  flex-basis: 0;
  transition: flex-grow var(--ot-d-slow) var(--ot-ease-out);
}

.spark__bar--ok {
  background: var(--ot-emerald);
}

.spark__bar--warning {
  background: var(--ot-amber);
}

.spark__bar--failed {
  background: var(--ot-danger);
}

.spark__none {
  position: absolute;
  inset: 0;
  display: none;
}

.tile__time {
  flex: none;
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

@media (prefers-reduced-motion: reduce) {
  .tile,
  .tile__dot {
    animation: none;
  }
}
</style>
