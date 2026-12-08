<template>
  <AppShell :page-title="t('routes.systemBackups')">
    <div class="bp">
      <SystemHero
        icon="bi bi-cloud-arrow-up"
        :stats="heroStats"
        :subtitle="t(`${KEY}.subtitle`)"
        :title="t(`${KEY}.title`)"
        tone="cyan"
      >
        <template #actions>
          <AppActionButton
            icon="bi bi-arrow-clockwise"
            :loading="loading"
            variant="ghost"
            @click="load"
          >
            {{ t(`${KEY}.actions.refresh`) }}
          </AppActionButton>
        </template>
      </SystemHero>

      <!-- A new backup -->
      <section v-if="canCreate" class="panel take">
        <div class="take__text">
          <h2 class="panel__title">{{ t(`${KEY}.take.title`) }}</h2>
          <p class="panel__lead">{{ t(`${KEY}.take.types.${type}`) }}</p>
        </div>
        <div class="take__controls">
          <SettingsSegmented
            v-model="type"
            :label="t(`${KEY}.take.title`)"
            :options="typeOptions"
          />
          <AppActionButton
            icon="bi bi-cloud-arrow-up"
            :loading="creating"
            variant="primary"
            @click="create"
          >
            {{ creating ? t(`${KEY}.take.working`) : t(`${KEY}.take.action`) }}
          </AppActionButton>
        </div>
      </section>

      <p v-if="loadError" class="notice" role="alert">
        <i class="bi bi-cloud-slash" aria-hidden="true"></i>{{ loadError }}
      </p>

      <!-- The backups kept -->
      <section class="panel">
        <header class="panel__head">
          <h2 class="panel__title">{{ t(`${KEY}.list.title`) }}</h2>
          <RouterLink
            v-if="canSettings"
            class="panel__link"
            :to="{ name: 'system-settings', hash: '#backups' }"
          >
            <i class="bi bi-sliders2" aria-hidden="true"></i>{{ t(`${KEY}.list.schedule`) }}
          </RouterLink>
        </header>

        <p v-if="!backups.length && !loading" class="empty">
          <i class="bi bi-cloud" aria-hidden="true"></i>{{ t(`${KEY}.list.empty`) }}
        </p>

        <ul v-else class="list">
          <li
            v-for="(backup, index) in backups"
            :key="backup.id"
            class="bk-line"
            :class="{ 'is-failed': backup.failed }"
            :style="{ '--i': index }"
          >
            <span class="bk-line__icon" :class="`bk-line__icon--${backup.type}`" aria-hidden="true">
              <i :class="TYPE_ICONS[backup.type]"></i>
            </span>

            <div class="bk-line__main">
              <div class="bk-line__title">
                <strong>{{ t(`${KEY}.take.typeNames.${backup.type}`) }}</strong>
                <span class="tag" :class="`tag--${backup.trigger}`">{{
                  t(`${KEY}.triggers.${backup.trigger}`)
                }}</span>
                <span v-if="backup.failed" class="tag tag--failed">{{
                  t(`${KEY}.status.failed`)
                }}</span>
                <span
                  v-else-if="backup.is_encrypted"
                  class="tag tag--lock"
                  :title="t(`${KEY}.encrypted`)"
                >
                  <i class="bi bi-lock-fill" aria-hidden="true"></i>
                </span>
              </div>
              <p class="bk-line__meta">
                <span>{{ formatDateTime(backup.started_at, locale) }}</span>
                <span v-if="backup.size_bytes">{{ formatBytes(backup.size_bytes, locale) }}</span>
                <span v-if="backup.meta?.tables_count">{{
                  t(`${KEY}.list.tables`, { n: backup.meta.tables_count })
                }}</span>
                <span v-if="backup.meta?.rows_count">{{
                  t(`${KEY}.list.rows`, { n: backup.meta.rows_count })
                }}</span>
                <span v-if="backup.meta?.files_count">{{
                  t(`${KEY}.list.files`, { n: backup.meta.files_count })
                }}</span>
                <span>{{
                  backup.initiator ? personName(backup.initiator) : t(`${KEY}.list.byScheduler`)
                }}</span>
              </p>
              <p v-if="!backup.available && !backup.failed" class="bk-line__note">
                {{ t(`${KEY}.list.notKept`) }}
              </p>
            </div>

            <div v-if="backup.available" class="bk-line__actions">
              <AppActionButton
                icon="bi bi-download"
                :loading="busy === `dl-${backup.id}`"
                variant="quiet"
                @click="download(backup)"
              >
                {{ t(`${KEY}.actions.download`) }}
              </AppActionButton>
              <AppActionButton
                v-if="canRestore"
                icon="bi bi-arrow-counterclockwise"
                variant="quiet"
                @click="openRestore(backup)"
              >
                {{ t(`${KEY}.actions.restore`) }}
              </AppActionButton>
              <AppIconButton
                v-if="canDelete"
                icon="bi bi-trash3"
                :title="t(`${KEY}.actions.delete`)"
                variant="danger"
                @click="toDelete = backup"
              />
            </div>
          </li>
        </ul>
      </section>

      <!-- Restores made -->
      <section v-if="restores.length" class="panel">
        <h2 class="panel__title">{{ t(`${KEY}.restores.title`) }}</h2>
        <ul class="list">
          <li
            v-for="entry in restores"
            :key="entry.id"
            class="bk-line bk-line--restore"
            :class="{ 'is-failed': entry.failed }"
          >
            <span class="bk-line__icon" aria-hidden="true"
              ><i class="bi bi-arrow-counterclockwise"></i
            ></span>
            <div class="bk-line__main">
              <div class="bk-line__title">
                <strong>{{
                  entry.backup
                    ? formatDateTime(entry.backup.started_at, locale)
                    : t(`${KEY}.restores.removed`)
                }}</strong>
                <span class="tag" :class="entry.failed ? 'tag--failed' : 'tag--ok'">{{
                  t(`${KEY}.status.${entry.status}`)
                }}</span>
              </div>
              <p class="bk-line__meta">
                <span>{{ formatDateTime(entry.started_at, locale) }}</span>
                <span v-if="entry.initiator">{{ personName(entry.initiator) }}</span>
                <span v-if="entry.meta?.rows">{{
                  t(`${KEY}.list.rows`, { n: entry.meta.rows })
                }}</span>
              </p>
              <p v-if="entry.notes" class="bk-line__note">{{ entry.notes }}</p>
            </div>
          </li>
        </ul>
      </section>

      <!-- Restoring -->
      <AppDialog
        :open="Boolean(toRestore)"
        :title="t(`${KEY}.restore.title`)"
        @close="toRestore = null"
      >
        <div v-if="toRestore" class="rd">
          <p class="rd__lead">
            {{ t(`${KEY}.restore.lead`, { at: formatDateTime(toRestore.started_at, locale) }) }}
          </p>

          <div class="rd__gate" :class="maintenanceOn ? 'is-ok' : 'is-blocked'">
            <i
              :class="maintenanceOn ? 'bi bi-check2-circle' : 'bi bi-cone-striped'"
              aria-hidden="true"
            ></i>
            <div>
              <strong>{{
                maintenanceOn
                  ? t(`${KEY}.restore.maintenanceOn`)
                  : t(`${KEY}.restore.maintenanceOff`)
              }}</strong>
              <RouterLink
                v-if="!maintenanceOn && canSettings"
                :to="{ name: 'system-settings', hash: '#maintenance' }"
                @click="toRestore = null"
              >
                {{ t(`${KEY}.restore.openMaintenance`) }}
              </RouterLink>
            </div>
          </div>

          <ul class="rd__facts">
            <li>
              <i class="bi bi-shield-check" aria-hidden="true"></i
              >{{ t(`${KEY}.restore.facts.safety`) }}
            </li>
            <li>
              <i class="bi bi-journal-text" aria-hidden="true"></i
              >{{ t(`${KEY}.restore.facts.trail`) }}
            </li>
            <li>
              <i class="bi bi-laptop" aria-hidden="true"></i
              >{{ t(`${KEY}.restore.facts.sessions`) }}
            </li>
            <li>
              <i class="bi bi-cone-striped" aria-hidden="true"></i
              >{{ t(`${KEY}.restore.facts.stays`) }}
            </li>
          </ul>

          <label class="rd__field">
            <span>{{ t(`${KEY}.restore.notes`) }}</span>
            <textarea v-model="restoreNotes" maxlength="500" rows="2"></textarea>
          </label>

          <label class="rd__check">
            <input v-model="understood" type="checkbox" />
            <span>{{ t(`${KEY}.restore.understand`) }}</span>
          </label>

          <div class="rd__actions">
            <AppActionButton variant="quiet" @click="toRestore = null">{{
              t('common.actions.cancel')
            }}</AppActionButton>
            <AppActionButton
              :disabled="!understood || !maintenanceOn"
              icon="bi bi-arrow-counterclockwise"
              :loading="busy === 'restore'"
              variant="danger"
              @click="restore"
            >
              {{ t(`${KEY}.restore.confirm`) }}
            </AppActionButton>
          </div>
        </div>
      </AppDialog>

      <AppConfirmDialog
        :cancel-text="t('common.actions.cancel')"
        :confirm-text="t(`${KEY}.actions.delete`)"
        :message="
          t(`${KEY}.deleteConfirm`, {
            at: toDelete ? formatDateTime(toDelete.started_at, locale) : '',
          })
        "
        :open="Boolean(toDelete)"
        :title="t(`${KEY}.actions.delete`)"
        @cancel="toDelete = null"
        @confirm="remove"
      />
    </div>
  </AppShell>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { saveBlob } from '@/api/client'
import AppShell from '@/components/layout/AppShell.vue'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppConfirmDialog from '@/components/common/AppConfirmDialog.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import AppIconButton from '@/components/common/AppIconButton.vue'
import SettingsSegmented from '@/features/user-settings/ui/components/SettingsSegmented.vue'
import { systemService } from '@/features/system/api/system.service'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import SystemHero from '@/features/system/ui/components/SystemHero.vue'
import { apiErrorCode, describeApiError } from '@/lib/apiErrors'
import { formatBytes, formatDateTime } from '@/lib/formatBytes'
import { relativeTime } from '@/lib/relativeTime'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'system.backups'

const TYPE_ICONS = {
  full: 'bi bi-boxes',
  database: 'bi bi-database',
  files: 'bi bi-folder2-open',
}

const { t, locale } = useI18n()
const toast = useToast()
const authStore = useAuthStore()
const statusStore = useSystemStatusStore()

const backups = ref([])
const restores = ref([])
const loading = ref(false)
const loadError = ref('')
const creating = ref(false)
const busy = ref('')
const type = ref('full')
const toRestore = ref(null)
const toDelete = ref(null)
const restoreNotes = ref('')
const understood = ref(false)

const canCreate = computed(() => authStore.hasPermission('system_backups.create'))
const canRestore = computed(() => authStore.hasPermission('system_backups.restore'))
const canDelete = computed(() => authStore.hasPermission('system_backups.delete'))
const canSettings = computed(() => authStore.hasPermission('settings.view'))
const maintenanceOn = computed(() => statusStore.maintenanceActive)

const typeOptions = computed(() =>
  ['full', 'database', 'files'].map((value) => ({
    value,
    label: t(`${KEY}.take.typeNames.${value}`),
    icon: TYPE_ICONS[value],
  })),
)

const kept = computed(() => backups.value.filter((b) => b.available))
const lastGood = computed(() =>
  backups.value.find((b) => b.status === 'completed' && b.trigger !== 'legacy'),
)

const heroStats = computed(() => [
  { key: 'kept', label: t(`${KEY}.stats.kept`), value: kept.value.length, icon: 'bi bi-archive' },
  {
    key: 'size',
    label: t(`${KEY}.stats.size`),
    value: formatBytes(
      kept.value.reduce((sum, b) => sum + (b.size_bytes || 0), 0),
      locale.value,
    ),
    icon: 'bi bi-hdd',
  },
  {
    key: 'last',
    label: t(`${KEY}.stats.last`),
    value: lastGood.value
      ? relativeTime(lastGood.value.finished_at || lastGood.value.started_at, locale.value)
      : t(`${KEY}.stats.never`),
    icon: 'bi bi-clock-history',
    tone: lastGood.value ? '' : 'warn',
  },
  {
    key: 'restores',
    label: t(`${KEY}.stats.restores`),
    value: restores.value.length,
    icon: 'bi bi-arrow-counterclockwise',
  },
])

function personName(person) {
  return locale.value === 'en'
    ? person.name_en || person.full_name
    : person.full_name || person.name_en
}

async function load() {
  loading.value = true
  try {
    const data = await systemService.getBackups()
    backups.value = data.backups
    restores.value = data.restores
    loadError.value = ''
  } catch (error) {
    loadError.value = describeApiError(error)
  } finally {
    loading.value = false
  }
}

async function create() {
  creating.value = true
  try {
    await systemService.createBackup(type.value)
    toast.success(t(`${KEY}.toasts.created`))
    await load()
  } catch (error) {
    toast.error(describeApiError(error))
  } finally {
    creating.value = false
  }
}

async function download(backup) {
  busy.value = `dl-${backup.id}`
  try {
    const { blob, fileName } = await systemService.downloadBackup(backup)
    saveBlob(blob, fileName)
  } catch (error) {
    if (apiErrorCode(error) !== 'AUTH_STEP_UP_REQUIRED') toast.error(describeApiError(error))
  } finally {
    busy.value = ''
  }
}

function openRestore(backup) {
  restoreNotes.value = ''
  understood.value = false
  toRestore.value = backup
  statusStore.refresh()
}

async function restore() {
  if (!toRestore.value) return
  busy.value = 'restore'
  try {
    await systemService.restoreBackup(toRestore.value.id, restoreNotes.value.trim())
    toast.success(t(`${KEY}.toasts.restored`))
    toRestore.value = null
    await load()
  } catch (error) {
    if (apiErrorCode(error) !== 'AUTH_STEP_UP_REQUIRED') toast.error(describeApiError(error))
    await load()
  } finally {
    busy.value = ''
  }
}

async function remove() {
  const backup = toDelete.value
  toDelete.value = null
  if (!backup) return
  try {
    await systemService.deleteBackup(backup.id)
    toast.success(t(`${KEY}.toasts.deleted`))
    await load()
  } catch (error) {
    if (apiErrorCode(error) !== 'AUTH_STEP_UP_REQUIRED') toast.error(describeApiError(error))
  }
}

onMounted(() => {
  load()
  statusStore.refresh()
})
</script>

<style scoped>
.bp {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(16px, 1.8vw, 24px);
  padding-bottom: 48px;
}

.panel {
  display: grid;
  gap: 14px;
  padding: 22px 24px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-xl);
  background: var(--ot-glass-strong);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  box-shadow: var(--ot-shadow-sm);
  animation: panel-in 620ms var(--ot-ease-out) backwards;
}

@keyframes panel-in {
  from {
    opacity: 0;
    transform: translateY(14px);
  }
}

.panel__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.panel__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 900;
}

.panel__lead {
  margin: 4px 0 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

.panel__link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-brand-700);
  text-decoration: none;
}

.take {
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
}

.take__controls {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}

.notice {
  display: flex;
  gap: 8px;
  margin: 0;
  padding: 12px 16px;
  border-radius: var(--ot-r-md);
  background: rgba(251, 113, 133, 0.14);
  color: #be123c;
  font-weight: 700;
}

.empty {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  color: var(--ot-text-muted);
  font-weight: 700;
}

.list {
  display: grid;
  gap: 1px;
  margin: 0;
  padding: 0;
  overflow: hidden;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-border);
  list-style: none;
}

.bk-line {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 14px 16px;
  background: var(--ot-surface);
  animation: row-in 480ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i, 0) * 45ms);
}

@keyframes row-in {
  from {
    opacity: 0;
    transform: translateX(-8px);
  }
}

.bk-line.is-failed {
  background: color-mix(in srgb, #fb7185 6%, var(--ot-surface));
}

.bk-line__icon {
  display: grid;
  place-items: center;
  flex: none;
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: linear-gradient(135deg, #cffafe, #a5f3fc);
  color: #0e7490;
  font-size: 18px;
}

.bk-line__icon--database {
  background: linear-gradient(135deg, #e0e7ff, #c7d2fe);
  color: #4338ca;
}

.bk-line__icon--files {
  background: linear-gradient(135deg, #fef3c7, #fde68a);
  color: #b45309;
}

.bk-line__main {
  display: grid;
  gap: 4px;
  flex: 1;
  min-width: 0;
}

.bk-line__title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 8px;
}

.bk-line__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 14px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.bk-line__note {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.bk-line__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}

.tag {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.68rem;
  font-weight: 800;
  color: var(--ot-text-muted);
}

.tag--scheduled {
  background: rgba(34, 211, 238, 0.14);
  color: #0e7490;
}

.tag--pre_restore {
  background: rgba(168, 85, 247, 0.14);
  color: #7e22ce;
}

.tag--failed {
  background: rgba(251, 113, 133, 0.16);
  color: #be123c;
}

.tag--ok {
  background: rgba(52, 211, 153, 0.16);
  color: #047857;
}

.tag--lock {
  color: #0e7490;
}

.rd {
  display: grid;
  gap: 14px;
}

.rd__lead {
  margin: 0;
  line-height: 1.7;
}

.rd__gate {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 14px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-sm);
}

.rd__gate i {
  font-size: 18px;
}

.rd__gate div {
  display: grid;
  gap: 4px;
}

.rd__gate.is-ok {
  background: rgba(52, 211, 153, 0.14);
  color: #047857;
}

.rd__gate.is-blocked {
  background: rgba(251, 191, 36, 0.16);
  color: #92400e;
}

.rd__gate a {
  font-weight: 800;
  color: inherit;
}

.rd__facts {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.rd__facts li {
  display: flex;
  gap: 8px;
}

.rd__facts i {
  color: var(--ot-brand-500);
}

.rd__field {
  display: grid;
  gap: 6px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.rd__field textarea {
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  font: inherit;
  resize: vertical;
}

.rd__check {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.rd__actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

@media (max-width: 720px) {
  .panel {
    padding: 18px 16px;
  }

  .take {
    grid-template-columns: minmax(0, 1fr);
  }

  .bk-line {
    flex-wrap: wrap;
  }

  .bk-line__actions {
    width: 100%;
  }
}
</style>
