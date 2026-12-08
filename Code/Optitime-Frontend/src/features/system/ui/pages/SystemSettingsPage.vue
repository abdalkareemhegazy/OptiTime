<template>
  <AppShell :page-title="t('routes.systemSettings')">
    <div ref="rootEl" class="ss">
      <SystemHero
        icon="bi bi-sliders2"
        :stats="heroStats"
        :subtitle="t(`${KEY}.subtitle`)"
        :title="t(`${KEY}.title`)"
        tone="violet"
      >
        <template #actions>
          <AppActionButton
            icon="bi bi-arrow-clockwise"
            :loading="loading"
            variant="ghost"
            @click="reload"
          >
            {{ t(`${KEY}.actions.refresh`) }}
          </AppActionButton>
        </template>
      </SystemHero>

      <p v-if="!canManage" class="readonly" role="note">
        <i class="bi bi-eye" aria-hidden="true"></i>
        {{ t(`${KEY}.readOnly`) }}
      </p>

      <transition name="swap" mode="out-in">
        <section v-if="loadError" key="error" class="empty" role="alert">
          <i class="bi bi-cloud-slash" aria-hidden="true"></i>
          <p>{{ loadError }}</p>
          <AppActionButton icon="bi bi-arrow-clockwise" variant="primary" @click="reload">
            {{ t(`${KEY}.actions.retry`) }}
          </AppActionButton>
        </section>

        <div v-else key="body" class="ss__body">
          <!-- Section strip for narrow screens; on desktop the sidebar lists the sections. -->
          <nav class="nav" :aria-label="t(`${KEY}.navLabel`)">
            <div class="nav__list">
              <a
                v-for="(key, index) in sectionKeys"
                :key="key"
                class="nav__item"
                :class="{ 'is-active': active === key }"
                :href="`#sys-${key}`"
                :style="{ '--i': index }"
                @click.prevent="goTo(key)"
              >
                <i :class="sectionIcon(key)" aria-hidden="true"></i>
                <span>{{ sectionLabel(key) }}</span>
                <span
                  v-if="key === 'maintenance' ? maintenanceDirty : dirtyGroups[key]"
                  class="nav__dot"
                  aria-hidden="true"
                ></span>
              </a>
            </div>
          </nav>

          <div class="cards">
            <MaintenanceCard
              data-reveal
              :can-manage="canManage"
              :dirty="maintenanceDirty"
              :draft="maintenanceDraft"
              :issues="maintenanceIssues"
              :ready="maintenanceReady"
              :revealed="revealed.has('maintenance')"
              :saving="savingMaintenance"
              :state="maintenance"
              @change="(field, value) => (maintenanceDraft[field] = value)"
              @discard="discardMaintenance"
              @save="saveMaintenance"
            />

            <SettingsCard
              v-for="group in groups"
              :key="group.group"
              :anchor="`sys-${group.group}`"
              data-reveal
              :description="t(`${KEY}.groups.${group.group}.subtitle`)"
              :dirty="dirtyGroups[group.group]"
              :icon="GROUP_ICONS[group.group] || 'bi bi-gear'"
              :note="
                group.step_up ? t(`${KEY}.stepUpNote`) : t(`${KEY}.groups.${group.group}.note`)
              "
              :note-icon="group.step_up ? 'bi bi-shield-lock' : 'bi bi-info-circle'"
              :revealed="revealed.has(group.group)"
              :save-disabled="!canManage || Object.keys(errorsFor(group.group)).length > 0"
              :saved="savedGroup === group.group"
              :saving="savingGroup === group.group"
              :style="{ '--reveal-delay': `${revealDelay[group.group] ?? 0}ms` }"
              :title="t(`${KEY}.groups.${group.group}.title`)"
              @discard="discard(group.group)"
              @save="save(group.group)"
            >
              <SettingControl
                v-for="(setting, index) in group.settings"
                :key="setting.key"
                v-model="drafts[group.group][setting.key]"
                :disabled="!canManage"
                :error="errorsFor(group.group)[setting.key] || ''"
                :index="index"
                :setting="setting"
                @reset="resetOne(group.group, setting.key)"
              />
            </SettingsCard>

            <div v-if="loading && !groups.length" class="skeleton" aria-hidden="true">
              <span v-for="n in 3" :key="n" class="skeleton__card"></span>
            </div>
          </div>
        </div>
      </transition>
    </div>
  </AppShell>
</template>

<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppShell from '@/components/layout/AppShell.vue'
import AppActionButton from '@/components/common/AppActionButton.vue'
import SettingsCard from '@/features/user-settings/ui/components/SettingsCard.vue'
import { useSectionSpy } from '@/features/navigation/model/composables/useSectionSpy'
import { useSystemSettingsPage } from '@/features/system/model/composables/useSystemSettingsPage'
import MaintenanceCard from '@/features/system/ui/components/MaintenanceCard.vue'
import SettingControl from '@/features/system/ui/components/SettingControl.vue'
import SystemHero from '@/features/system/ui/components/SystemHero.vue'
import { relativeTime } from '@/lib/relativeTime'

const KEY = 'system.settings'

const GROUP_ICONS = {
  app: 'bi bi-bank',
  security: 'bi bi-shield-lock',
  scheduling: 'bi bi-cpu',
  files: 'bi bi-paperclip',
  backups: 'bi bi-cloud-arrow-up',
  exports: 'bi bi-box-arrow-up-right',
}

const { t, locale } = useI18n()
const page = useSystemSettingsPage()
const {
  groups,
  drafts,
  loading,
  loadError,
  savingGroup,
  savedGroup,
  canManage,
  dirtyGroups,
  errorsFor,
  save,
  discard,
  resetOne,
  maintenance,
  maintenanceDraft,
  maintenanceDirty,
  maintenanceIssues,
  maintenanceReady,
  savingMaintenance,
  saveMaintenance,
  discardMaintenance,
  changedCount,
  lastChange,
} = page

const rootEl = ref(null)
const sectionKeys = computed(() => ['maintenance', ...groups.value.map((g) => g.group)])
const { active, revealed, revealDelay, goTo, observe, followHash } = useSectionSpy({
  rootEl,
  keys: () => sectionKeys.value,
  prefix: 'sys-',
})

function sectionLabel(key) {
  return key === 'maintenance' ? t(`${KEY}.maintenance.title`) : t(`${KEY}.groups.${key}.title`)
}

function sectionIcon(key) {
  return key === 'maintenance' ? 'bi bi-cone-striped' : GROUP_ICONS[key] || 'bi bi-gear'
}

const heroStats = computed(() => [
  {
    key: 'groups',
    label: t(`${KEY}.stats.groups`),
    value: groups.value.length,
    icon: 'bi bi-collection',
  },
  {
    key: 'custom',
    label: t(`${KEY}.stats.custom`),
    value: changedCount.value,
    icon: 'bi bi-pencil-square',
  },
  {
    key: 'maintenance',
    label: t(`${KEY}.stats.maintenance`),
    value: maintenanceReady.value
      ? t(
          `${KEY}.maintenance.state.${maintenance.value.active ? 'active' : maintenance.value.scheduled ? 'scheduled' : 'open'}`,
        )
      : '…',
    icon: 'bi bi-cone-striped',
    tone: maintenance.value.active ? 'bad' : maintenance.value.scheduled ? 'warn' : 'good',
  },
  {
    key: 'last',
    label: t(`${KEY}.stats.lastChange`),
    value: lastChange.value
      ? relativeTime(lastChange.value.updated_at, locale.value)
      : t(`${KEY}.stats.never`),
    icon: 'bi bi-clock-history',
  },
])

async function reload() {
  await page.load()
  await nextTick()
  observe()
}

onMounted(async () => {
  await reload()
  followHash()
})
</script>

<style scoped>
.ss {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(16px, 1.8vw, 24px);
  max-width: 1060px;
  margin-inline: auto;
  padding-bottom: 48px;
}

.ss__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.cards {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(16px, 1.8vw, 22px);
  min-width: 0;
}

.readonly {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 10px 14px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.empty {
  display: grid;
  justify-items: center;
  gap: 12px;
  padding: 48px 20px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-lg);
  text-align: center;
  color: var(--ot-text-muted);
}

.empty i {
  font-size: 30px;
  color: var(--ot-brand-500);
}

.empty p {
  margin: 0;
  font-weight: 700;
}

.skeleton {
  display: grid;
  gap: 18px;
}

.skeleton__card {
  height: 180px;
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

.nav {
  display: none;
}

.nav__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--ot-amber);
}

@media (max-width: 992px) {
  .nav {
    display: block;
    position: sticky;
    top: 0;
    z-index: 6;
    padding-block: 8px;
    background: color-mix(in srgb, var(--ot-bg) 88%, transparent);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
  }

  .nav__list {
    display: flex;
    gap: 6px;
    overflow-x: auto;
    scrollbar-width: none;
  }

  .nav__list::-webkit-scrollbar {
    display: none;
  }

  .nav__item {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
    height: 38px;
    padding: 0 14px;
    border-radius: var(--ot-r-pill);
    background: var(--ot-surface);
    border: 1px solid var(--ot-border);
    color: var(--ot-text-muted);
    font-size: var(--ot-t-sm);
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    transition:
      color var(--ot-d-base) var(--ot-ease),
      background var(--ot-d-base) var(--ot-ease);
    animation: nav-in 520ms var(--ot-ease-out) both;
    animation-delay: calc(160ms + var(--i) * 60ms);
  }

  .nav__item.is-active {
    background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-brand-700));
    border-color: transparent;
    color: #fff;
  }

  .cards > [data-reveal] {
    scroll-margin-top: 70px;
  }
}

@keyframes nav-in {
  from {
    opacity: 0;
    transform: translateY(8px);
  }
}

.swap-enter-active,
.swap-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.swap-enter-from,
.swap-leave-to {
  opacity: 0;
}
</style>
