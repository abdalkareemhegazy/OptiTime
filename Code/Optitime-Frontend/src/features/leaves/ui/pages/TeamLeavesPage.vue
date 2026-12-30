<template>
  <div class="qp lp">
    <!-- Hero -->
    <header class="qh lp__hero lp__hero--team">
      <div class="qh__cover" aria-hidden="true">
        <span class="qh__orb qh__orb--a"></span>
        <span class="qh__orb qh__orb--b"></span>
        <span class="qh__mesh"></span>
      </div>

      <div class="qh__body">
        <div class="qh__rig" aria-hidden="true">
          <div class="qh__rig-inner">
            <span class="qh__box qh__box--base"></span>
            <span class="qh__box qh__box--top">
              <i class="bi bi-calendar2-x qh__face"></i>
            </span>
          </div>
        </div>
        <div class="qh__text">
          <h1 class="qh__title">{{ t(`${KEY}.team.title`) }}</h1>
          <p class="qh__subtitle">{{ t(`${KEY}.team.subtitle`) }}</p>
        </div>
      </div>

      <dl class="qh__stats lp__stats">
        <div
          v-for="(stat, index) in statCells"
          :key="stat.key"
          class="stat"
          :style="{ '--s': index }"
        >
          <dt class="stat__label">
            <i :class="stat.icon" aria-hidden="true"></i>
            {{ t(`${KEY}.statuses.${stat.key}`) }}
          </dt>
          <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
            <AppCountUp :delay="index * 80" :value="Number(counts[stat.key] || 0)" />
          </dd>
        </div>
      </dl>
    </header>

    <div class="qbar">
      <div class="qbar__chips" role="group" :aria-label="t(`${KEY}.team.label`)">
        <button
          v-for="status in STATUSES"
          :key="status"
          type="button"
          class="fchip"
          :class="{ 'is-on': filters.status === status }"
          :aria-pressed="filters.status === status ? 'true' : 'false'"
          @click="filters.status = status"
        >
          {{ t(`${KEY}.statuses.${status}`) }}
          <span class="fchip__count">{{ number(counts[status] || 0) }}</span>
        </button>
      </div>
      <label class="qbar__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          v-model="filters.search"
          type="search"
          :placeholder="t(`${KEY}.team.search`)"
          :aria-label="t(`${KEY}.team.search`)"
        />
      </label>
    </div>

    <section v-if="loadError" class="qempty" role="alert">
      <span class="qempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
      <h2 class="qempty__title">{{ t(`${KEY}.errors.title`) }}</h2>
      <p class="qempty__text">{{ loadError }}</p>
      <AppButton icon="bi bi-arrow-clockwise" @click="reload">{{ t(`${KEY}.retry`) }}</AppButton>
    </section>

    <div v-else-if="loading" class="qlist" aria-busy="true">
      <div v-for="n in 3" :key="n" class="skel">
        <span class="skel__block skel__block--title"></span>
        <span class="skel__block skel__block--sub"></span>
      </div>
    </div>

    <transition v-else name="swap" mode="out-in">
      <ul v-if="leaves.length" :key="filters.status" class="lp__list">
        <li v-for="(leave, index) in leaves" :key="leave.id">
          <LeaveRow
            :index="index"
            :leave="leave"
            :open="panel.open && panel.id === leave.id"
            team
            @open="openLeave(leave.id)"
          />
        </li>
      </ul>
      <section v-else :key="`${filters.status}-empty`" class="qempty">
        <span class="qempty__icon"
          ><i
            :class="filters.status === 'pending_manager' ? 'bi bi-inbox' : 'bi bi-calendar2'"
            aria-hidden="true"
          ></i
        ></span>
        <h2 class="qempty__title">
          {{
            t(
              `${KEY}.team.empty.${filters.status === 'pending_manager' ? 'pending' : 'other'}.title`,
            )
          }}
        </h2>
        <p class="qempty__text">
          {{
            t(
              `${KEY}.team.empty.${filters.status === 'pending_manager' ? 'pending' : 'other'}.text`,
            )
          }}
        </p>
      </section>
    </transition>
  </div>

  <AppSidePanel
    :close-label="t(`${KEY}.panel.close`)"
    :eyebrow="t(`${KEY}.panel.teamEyebrow`)"
    icon="bi bi-calendar2-x"
    :open="panel.open"
    :title="panel.leave?.person ? localName(panel.leave.person) : t(`${KEY}.panel.title`)"
    tone="emerald"
    @close="closeLeave"
  >
    <p v-if="panel.error && !panel.leave?.sittings" class="lp__locked" role="alert">
      <i class="bi bi-exclamation-circle" aria-hidden="true"></i>{{ panel.error }}
    </p>
    <div v-else-if="!panel.leave?.sittings" class="lp__wait" aria-busy="true">
      <span v-for="n in 3" :key="n" class="skel"
        ><span class="skel__block skel__block--title"></span
      ></span>
    </div>
    <LeaveDetails v-else :leave="panel.leave" team>
      <template v-if="panel.leave.status === 'approved' && canFollowCover" #cover-link>
        <RouterLink
          class="lp__link"
          :to="{ name: 'substitutes', query: { leave: panel.leave.id } }"
        >
          <i class="bi bi-person-arms-up" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.followCover`) }}
        </RouterLink>
      </template>
    </LeaveDetails>

    <template v-if="panel.leave?.sittings && footShown" #foot>
      <!-- A decision being written -->
      <div v-if="panel.mode" class="lp__decide">
        <label class="lp__note" :class="{ 'is-bad': panel.missing }">
          <span>{{ t(`${KEY}.panel.notes.${panel.mode}`) }}</span>
          <textarea
            v-model="panel.comment"
            :maxlength="panel.mode === 'withdraw' ? 500 : 1000"
            rows="2"
          ></textarea>
          <small v-if="panel.missing">{{ t(`${KEY}.panel.reasonRequired`) }}</small>
        </label>
        <div class="lp__foot">
          <AppButton type="button" @click="askFor('')">
            {{ t('common.actions.cancel') }}
          </AppButton>
          <AppButton
            variant="primary"
            :icon="SEND_ICONS[panel.mode]"
            :loading="panel.busy"
            type="button"
            @click="send"
          >
            {{ t(`${KEY}.panel.send.${panel.mode}`) }}
          </AppButton>
        </div>
      </div>
      <!-- The choices -->
      <div v-else class="lp__foot">
        <template v-if="canDecide">
          <AppButton icon="bi bi-x-lg" type="button" @click="askFor('reject')">
            {{ t(`${KEY}.panel.reject`) }}
          </AppButton>
          <AppButton variant="primary" icon="bi bi-check2" type="button" @click="askFor('approve')">
            {{ t(`${KEY}.panel.approve`) }}
          </AppButton>
        </template>
        <AppButton
          v-else-if="canPull"
          icon="bi bi-arrow-counterclockwise"
          type="button"
          @click="askFor('withdraw')"
        >
          {{ t(`${KEY}.panel.withdraw`) }}
        </AppButton>
      </div>
    </template>
  </AppSidePanel>
</template>

<script setup>
/**
 * Leave requests (Phase 6, step 9, part 3): the leave asked for by the
 * teachers a head or a dean answers for, the waiting first; opened with the
 * lectures it falls on, approved (each then waits for a substitute, and the
 * coordinators are told), refused with a reason, or withdrawn.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import { canWithdraw } from '@/features/leaves/lib/leaves'
import { useTeamLeavesPage } from '@/features/leaves/model/composables/useTeamLeavesPage'
import LeaveDetails from '@/features/leaves/ui/components/LeaveDetails.vue'
import LeaveRow from '@/features/leaves/ui/components/LeaveRow.vue'
import { useAuthStore } from '@/store/auth.store'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'

const SEND_ICONS = {
  approve: 'bi bi-check2-circle',
  reject: 'bi bi-x-circle',
  withdraw: 'bi bi-arrow-counterclockwise',
}

const { t } = useI18n()
const auth = useAuthStore()
const {
  KEY,
  STATUSES,
  loading,
  loadError,
  filters,
  leaves,
  counts,
  reload,
  panel,
  openLeave,
  closeLeave,
  askFor,
  send,
} = useTeamLeavesPage()

const statCells = [
  { key: 'pending_manager', icon: 'bi bi-hourglass-split', tone: 'warn' },
  { key: 'approved', icon: 'bi bi-check2-circle' },
  { key: 'rejected', icon: 'bi bi-x-circle' },
  { key: 'cancelled', icon: 'bi bi-arrow-counterclockwise' },
]

const canFollowCover = computed(() =>
  auth.hasAnyPermission(['substitutions.view', 'substitutions.manage']),
)
const canDecide = computed(
  () => panel.leave?.status === 'pending_manager' && panel.leave?.can_decide !== false,
)
const canPull = computed(
  () =>
    panel.leave?.status === 'approved' &&
    panel.leave?.can_decide !== false &&
    canWithdraw(panel.leave),
)
const footShown = computed(() => canDecide.value || canPull.value)
</script>

<style scoped src="@/features/room-bookings/ui/styles/bookings-page.css"></style>
<style scoped src="@/features/leaves/ui/styles/leaves-page.css"></style>
