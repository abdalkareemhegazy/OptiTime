<template>
  <AppShell :page-title="t('routes.systemHealth')">
    <div class="hp">
      <SystemHero
        :icon="overall === 'ok' ? 'bi bi-heart-pulse' : 'bi bi-activity'"
        :stats="heroStats"
        :subtitle="t(`${KEY}.subtitle`)"
        :title="t(`${KEY}.title`)"
        :tone="overall === 'failed' ? 'rose' : overall === 'warning' ? 'amber' : 'emerald'"
      >
        <template #actions>
          <AppActionButton
            icon="bi bi-play-circle"
            :loading="running"
            variant="primary"
            @click="runNow"
          >
            {{ t(`${KEY}.actions.run`) }}
          </AppActionButton>
        </template>
      </SystemHero>

      <p v-if="loadError" class="notice notice--bad" role="alert">
        <i class="bi bi-cloud-slash" aria-hidden="true"></i>{{ loadError }}
      </p>

      <!-- The checks -->
      <section class="block" :aria-label="t(`${KEY}.checksTitle`)">
        <header class="block__head">
          <h2 class="block__title">{{ t(`${KEY}.checksTitle`) }}</h2>
          <span class="block__meta">
            <i class="bi bi-arrow-repeat" :class="{ spin: refreshing }" aria-hidden="true"></i>
            {{ checkedAt ? t(`${KEY}.checkedAt`, { at: relativeTime(checkedAt, locale) }) : '' }}
          </span>
        </header>
        <div class="tiles">
          <HealthCheckTile
            v-for="(check, index) in checks"
            :key="check.name"
            :check="check"
            :history="history[check.name] || {}"
            :index="index"
          />
          <template v-if="!checks.length">
            <span v-for="n in 6" :key="n" class="tiles__ghost" aria-hidden="true"></span>
          </template>
        </div>
      </section>

      <!-- Background work -->
      <section class="block">
        <header class="block__head">
          <h2 class="block__title">{{ t(`${KEY}.queues.title`) }}</h2>
          <span class="chip" dir="ltr">{{ queues.driver || '—' }}</span>
        </header>
        <p class="block__lead">
          {{ t(`${KEY}.queues.driverNote.${queues.driver === 'sync' ? 'sync' : 'worker'}`) }}
        </p>

        <div class="gen">
          <div
            v-for="key in ['queued', 'running', 'completed', 'failed']"
            :key="key"
            class="gen__cell"
            :class="`gen__cell--${key}`"
          >
            <span class="gen__label">{{ t(`${KEY}.queues.generation.${key}`) }}</span>
            <strong class="gen__value"
              ><AppCountUp :value="queues.generation?.[key] || 0"
            /></strong>
          </div>
        </div>
        <p class="block__caption">{{ t(`${KEY}.queues.generationNote`) }}</p>

        <div v-if="queues.pending?.length" class="pending">
          <div v-for="row in queues.pending" :key="row.queue" class="pending__row">
            <span class="pending__queue" dir="ltr">{{ row.queue }}</span>
            <span>{{ t(`${KEY}.queues.waiting`, { n: row.count }) }}</span>
            <span class="pending__since">{{
              row.oldest_at ? relativeTime(row.oldest_at, locale) : ''
            }}</span>
          </div>
        </div>

        <div class="failed">
          <header class="failed__head">
            <h3 class="failed__title">
              {{ t(`${KEY}.queues.failedTitle`) }}
              <span class="count">{{ queues.failed_total || 0 }}</span>
            </h3>
            <div v-if="queues.failed?.length" class="failed__actions">
              <AppActionButton
                icon="bi bi-arrow-counterclockwise"
                :loading="acting === 'retry'"
                @click="retry('all')"
              >
                {{ t(`${KEY}.queues.retryAll`) }}
              </AppActionButton>
              <AppActionButton
                icon="bi bi-trash3"
                :loading="acting === 'forget'"
                variant="danger"
                @click="confirmForget = true"
              >
                {{ t(`${KEY}.queues.forgetAll`) }}
              </AppActionButton>
            </div>
          </header>

          <p v-if="!queues.failed?.length" class="failed__empty">
            <i class="bi bi-check2-circle" aria-hidden="true"></i
            >{{ t(`${KEY}.queues.noFailures`) }}
          </p>
          <ul v-else class="jobs">
            <li v-for="job in queues.failed" :key="job.id" class="job">
              <div class="job__main">
                <strong class="job__name" dir="ltr">{{ job.job }}</strong>
                <span class="job__meta">
                  {{ t(`${KEY}.queues.attempts`, { n: job.attempts }) }} ·
                  {{ job.failed_at ? relativeTime(job.failed_at, locale) : '' }}
                </span>
                <details class="job__tech">
                  <summary>{{ t(`${KEY}.queues.technical`) }}</summary>
                  <code dir="ltr">{{ job.exception }}: {{ job.detail }}</code>
                </details>
              </div>
              <div class="job__actions">
                <AppActionButton
                  icon="bi bi-arrow-counterclockwise"
                  variant="quiet"
                  @click="retry([job.id])"
                >
                  {{ t(`${KEY}.queues.retry`) }}
                </AppActionButton>
                <AppActionButton icon="bi bi-x-lg" variant="quiet" @click="forget([job.id])">
                  {{ t(`${KEY}.queues.forget`) }}
                </AppActionButton>
              </div>
            </li>
          </ul>
        </div>
      </section>

      <AppConfirmDialog
        :cancel-text="t('common.actions.cancel')"
        :confirm-text="t(`${KEY}.queues.forgetAll`)"
        :message="t(`${KEY}.queues.forgetConfirm`, { n: queues.failed_total || 0 })"
        :open="confirmForget"
        :title="t(`${KEY}.queues.forgetAll`)"
        @cancel="confirmForget = false"
        @confirm="forgetAll"
      />
    </div>
  </AppShell>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppShell from '@/components/layout/AppShell.vue'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppConfirmDialog from '@/components/common/AppConfirmDialog.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import { systemService } from '@/features/system/api/system.service'
import HealthCheckTile from '@/features/system/ui/components/HealthCheckTile.vue'
import SystemHero from '@/features/system/ui/components/SystemHero.vue'
import { describeApiError } from '@/lib/apiErrors'
import { relativeTime } from '@/lib/relativeTime'

const KEY = 'system.health'
const REFRESH_MS = 60 * 1000

const { t, locale } = useI18n()
const toast = useToast()

const checks = ref([])
const history = ref({})
const overall = ref('ok')
const checkedAt = ref('')
const queues = ref({})
const loadError = ref('')
const running = ref(false)
const refreshing = ref(false)
const acting = ref('')
const confirmForget = ref(false)
let timer = null

const counts = computed(() => ({
  ok: checks.value.filter((c) => c.status === 'ok').length,
  warning: checks.value.filter((c) => c.status === 'warning').length,
  failed: checks.value.filter((c) => c.status === 'failed').length,
}))

const heroStats = computed(() => [
  {
    key: 'overall',
    label: t(`${KEY}.stats.overall`),
    value: t(`${KEY}.overall.${overall.value}`),
    icon: 'bi bi-heart-pulse',
    tone: overall.value === 'ok' ? 'good' : overall.value === 'warning' ? 'warn' : 'bad',
  },
  { key: 'ok', label: t(`${KEY}.stats.ok`), value: counts.value.ok, icon: 'bi bi-check2-circle' },
  {
    key: 'warning',
    label: t(`${KEY}.stats.warning`),
    value: counts.value.warning,
    icon: 'bi bi-exclamation-triangle',
    tone: counts.value.warning ? 'warn' : '',
  },
  {
    key: 'failed',
    label: t(`${KEY}.stats.failedJobs`),
    value: queues.value.failed_total || 0,
    icon: 'bi bi-x-octagon',
    tone: queues.value.failed_total ? 'bad' : '',
  },
])

function apply(data) {
  checks.value = Array.isArray(data.checks) ? data.checks : []
  history.value = data.history ?? {}
  overall.value = data.status || 'ok'
  checkedAt.value = data.checked_at || ''
}

async function load() {
  refreshing.value = true
  try {
    const [health, queueData] = await Promise.all([
      systemService.getHealth(),
      systemService.getQueues(),
    ])
    apply(health)
    queues.value = queueData
    loadError.value = ''
  } catch (error) {
    loadError.value = describeApiError(error)
  } finally {
    refreshing.value = false
  }
}

async function runNow() {
  running.value = true
  try {
    apply(await systemService.runHealth())
    toast.success(t(`${KEY}.toasts.ran`))
  } catch (error) {
    toast.error(describeApiError(error))
  } finally {
    running.value = false
  }
}

async function retry(ids) {
  acting.value = 'retry'
  try {
    const result = await systemService.retryJobs(ids)
    toast.success(t(`${KEY}.toasts.retried`, { n: result?.retried ?? 0 }))
    queues.value = await systemService.getQueues()
  } catch (error) {
    toast.error(describeApiError(error))
  } finally {
    acting.value = ''
  }
}

async function forget(ids) {
  acting.value = 'forget'
  try {
    const result = await systemService.forgetJobs(ids)
    toast.success(t(`${KEY}.toasts.forgotten`, { n: result?.forgotten ?? 0 }))
    queues.value = await systemService.getQueues()
  } catch (error) {
    toast.error(describeApiError(error))
  } finally {
    acting.value = ''
  }
}

async function forgetAll() {
  confirmForget.value = false
  await forget('all')
}

onMounted(() => {
  load()
  timer = window.setInterval(load, REFRESH_MS)
})

onBeforeUnmount(() => window.clearInterval(timer))
</script>

<style scoped>
.hp {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(16px, 1.8vw, 24px);
  padding-bottom: 48px;
}

.notice {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 12px 16px;
  border-radius: var(--ot-r-md);
  font-weight: 700;
  font-size: var(--ot-t-sm);
}

.notice--bad {
  background: rgba(251, 113, 133, 0.14);
  color: #be123c;
}

.block {
  display: grid;
  gap: 14px;
  padding: 22px 24px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-xl);
  background: var(--ot-glass-strong);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  box-shadow: var(--ot-shadow-sm);
  animation: block-in 620ms var(--ot-ease-out) backwards;
}

@keyframes block-in {
  from {
    opacity: 0;
    transform: translateY(14px);
  }
}

.block__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
}

.block__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
}

.block__meta,
.block__caption,
.block__lead {
  margin: 0;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.block__lead {
  display: block;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: 1.6;
}

.spin {
  animation: spin 900ms linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

.tiles {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 14px;
}

.tiles__ghost {
  height: 170px;
  border-radius: var(--ot-r-lg);
  background: linear-gradient(90deg, var(--ot-surface-3), var(--ot-surface), var(--ot-surface-3));
  background-size: 200% 100%;
  animation: shimmer 1.4s linear infinite;
}

@keyframes shimmer {
  to {
    background-position: -200% 0;
  }
}

.chip {
  padding: 3px 12px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
}

.gen {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  overflow: hidden;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-border);
}

.gen__cell {
  display: grid;
  gap: 2px;
  padding: 12px 16px;
  background: var(--ot-surface);
}

.gen__label {
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.gen__value {
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.gen__cell--running .gen__value {
  color: var(--ot-brand-600);
}

.gen__cell--failed .gen__value {
  color: #be123c;
}

.pending {
  display: grid;
  gap: 6px;
}

.pending__row {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 14px;
  padding: 10px 14px;
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-sm);
}

.pending__queue {
  font-weight: 800;
}

.pending__since {
  color: var(--ot-text-faint);
}

.failed {
  display: grid;
  gap: 10px;
  padding-top: 14px;
  border-top: 1px solid var(--ot-border-soft);
}

.failed__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.failed__title {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 800;
}

.count {
  padding: 1px 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
}

.failed__actions {
  display: flex;
  gap: 8px;
}

.failed__empty {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: #047857;
}

.jobs {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.job {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.job__main {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.job__name {
  font-size: var(--ot-t-sm);
}

.job__meta {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.job__tech summary {
  cursor: pointer;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-brand-700);
}

.job__tech code {
  display: block;
  margin-top: 6px;
  padding: 8px 10px;
  border-radius: var(--ot-r-xs);
  background: var(--ot-surface-3);
  font-size: 0.72rem;
  white-space: pre-wrap;
  word-break: break-word;
}

.job__actions {
  display: flex;
  gap: 6px;
}

@media (max-width: 720px) {
  .block {
    padding: 18px 16px;
  }

  .gen {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
