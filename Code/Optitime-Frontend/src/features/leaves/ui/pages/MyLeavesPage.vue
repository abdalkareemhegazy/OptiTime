<template>
  <div class="qp lp">
    <!-- Hero -->
    <header class="qh lp__hero">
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
              <i class="bi bi-airplane qh__face"></i>
            </span>
          </div>
        </div>
        <div class="qh__text">
          <h1 class="qh__title">{{ t(`${KEY}.mine.title`) }}</h1>
          <p class="qh__subtitle">{{ t(`${KEY}.mine.subtitle`) }}</p>
        </div>
        <div v-if="data" class="qh__actions">
          <AppButton variant="primary" icon="bi bi-plus-lg" type="button" @click="asking = true">
            {{ t(`${KEY}.mine.ask`) }}
          </AppButton>
        </div>
      </div>

      <dl class="qh__stats qh__stats--3">
        <div
          v-for="(stat, index) in statCells"
          :key="stat.key"
          class="stat"
          :style="{ '--s': index }"
        >
          <dt class="stat__label">
            <i :class="stat.icon" aria-hidden="true"></i>
            {{ t(`${KEY}.mine.stats.${stat.key}`) }}
          </dt>
          <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
            <AppCountUp :delay="index * 80" :value="stats[stat.key]" />
          </dd>
        </div>
      </dl>
    </header>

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

    <template v-else>
      <div class="qbar">
        <div class="qbar__chips" role="group" :aria-label="t(`${KEY}.mine.label`)">
          <button
            v-for="option in ['current', 'past']"
            :key="option"
            type="button"
            class="fchip"
            :class="{ 'is-on': focus === option }"
            :aria-pressed="focus === option ? 'true' : 'false'"
            @click="focus = option"
          >
            {{ t(`${KEY}.mine.${option}`) }}
            <span class="fchip__count">{{
              number(option === 'current' ? current.length : past.length)
            }}</span>
          </button>
        </div>
      </div>

      <transition name="swap" mode="out-in">
        <ul v-if="shown.length" :key="focus" class="lp__list">
          <li v-for="(leave, index) in shown" :key="leave.id">
            <LeaveRow
              :index="index"
              :leave="leave"
              :open="panel.open && panel.id === leave.id"
              @open="openLeave(leave.id)"
            />
          </li>
        </ul>
        <section v-else :key="`${focus}-empty`" class="qempty">
          <span class="qempty__icon"
            ><i
              :class="focus === 'current' ? 'bi bi-sun' : 'bi bi-clock-history'"
              aria-hidden="true"
            ></i
          ></span>
          <h2 class="qempty__title">{{ t(`${KEY}.mine.empty.${focus}.title`) }}</h2>
          <p class="qempty__text">{{ t(`${KEY}.mine.empty.${focus}.text`) }}</p>
          <AppButton v-if="focus === 'current'" icon="bi bi-plus-lg" @click="asking = true">{{
            t(`${KEY}.mine.ask`)
          }}</AppButton>
        </section>
      </transition>
    </template>
  </div>

  <LeaveForm
    :colleagues="data?.colleagues ?? []"
    :max-days="Number(data?.max_days) || 120"
    :open="asking"
    :past-days="Number(data?.past_days) || 30"
    :teaches="Boolean(data?.teaches)"
    :types="data?.types?.length ? data.types : undefined"
    @asked="asked"
    @close="asking = false"
  />

  <AppSidePanel
    :close-label="t(`${KEY}.panel.close`)"
    :eyebrow="t(`${KEY}.panel.mineEyebrow`)"
    icon="bi bi-airplane"
    :open="panel.open && Boolean(opened)"
    :title="opened ? rangeText(opened, locale) : ''"
    tone="emerald"
    @close="closeLeave"
  >
    <LeaveDetails v-if="opened" :leave="opened" />
    <template v-if="opened && canWithdraw(opened)" #foot>
      <div v-if="panel.withdrawing" class="lp__withdraw">
        <label class="lp__note">
          <span>{{ t(`${KEY}.panel.withdrawNote`) }}</span>
          <textarea v-model="panel.note" maxlength="500" rows="2"></textarea>
        </label>
        <div class="lp__foot">
          <AppButton type="button" @click="panel.withdrawing = false">
            {{ t('common.actions.cancel') }}
          </AppButton>
          <AppButton
            variant="primary"
            icon="bi bi-arrow-counterclockwise"
            :loading="panel.busy"
            type="button"
            @click="withdraw"
          >
            {{ t(`${KEY}.panel.withdrawSend`) }}
          </AppButton>
        </div>
      </div>
      <div v-else class="lp__foot">
        <AppButton
          icon="bi bi-arrow-counterclockwise"
          type="button"
          @click="panel.withdrawing = true"
        >
          {{ t(`${KEY}.panel.withdraw`) }}
        </AppButton>
      </div>
    </template>
  </AppSidePanel>
</template>

<script setup>
/**
 * My leaves (Phase 6, step 9, part 3): ask for a leave, follow the decision,
 * see the lectures it falls on and who teaches each meanwhile, withdraw it
 * while it stands.
 */
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import { canWithdraw, rangeText } from '@/features/leaves/lib/leaves'
import { useMyLeavesPage } from '@/features/leaves/model/composables/useMyLeavesPage'
import LeaveDetails from '@/features/leaves/ui/components/LeaveDetails.vue'
import LeaveForm from '@/features/leaves/ui/components/LeaveForm.vue'
import LeaveRow from '@/features/leaves/ui/components/LeaveRow.vue'
import { number } from '@/lib/formats'

const { t, locale } = useI18n()
const {
  KEY,
  loading,
  loadError,
  data,
  focus,
  asking,
  current,
  past,
  shown,
  stats,
  reload,
  panel,
  opened,
  openLeave,
  closeLeave,
  withdraw,
  asked,
} = useMyLeavesPage()

const statCells = [
  { key: 'pending', icon: 'bi bi-hourglass-split', tone: 'warn' },
  { key: 'coming', icon: 'bi bi-calendar-check' },
  { key: 'days', icon: 'bi bi-sun' },
]
</script>

<style scoped src="@/features/room-bookings/ui/styles/bookings-page.css"></style>
<style scoped src="@/features/leaves/ui/styles/leaves-page.css"></style>
