<template>
  <div class="ot-page">
    <RegisterHead :answer="answer">
      <template #line>
        <i class="bi bi-laptop" aria-hidden="true"></i>
        <span>{{ t(`${KEY}.line`) }}</span>
      </template>
      <template #actions>
        <div class="ot-presses">
          <RegisterGuide :base="`${KEY}.guide`" :eyebrow="t(`${KEY}.title`)" :steps="STEPS" />
          <AppButton
            :disabled="!own.initialized"
            icon="bi bi-file-earmark-text"
            :loading="Boolean(busy)"
            @click="print"
          >
            {{ t('pages.equipment.statement') }}
          </AppButton>
        </div>
      </template>
      <template v-if="answer?.key === 'waiting'" #press>
        <div>
          <AppButton
            icon="bi bi-check2-all"
            :loading="sending.length === waiting.length"
            size="small"
            variant="primary"
            @click="confirm(waiting)"
          >
            {{ counted(`${KEY}.confirm.all`, waiting.length) }}
          </AppButton>
        </div>
      </template>
    </RegisterHead>

    <AppEmpty
      v-if="own.loadError && !own.initialized"
      error
      icon="bi bi-wifi-off"
      :text="t(`${EMPTY}.errorText`)"
      :title="t(`${EMPTY}.errorTitle`)"
    >
      <AppButton icon="bi bi-arrow-clockwise" :loading="own.loading" @click="own.refresh()">
        {{ t(`${EMPTY}.retry`) }}
      </AppButton>
    </AppEmpty>
    <RegisterWait v-else-if="!own.initialized" class="ot-paper" :rows="2" />

    <LoansPaper v-if="now.length" v-slot="{ loan, at }" :title="t(`${KEY}.now`)" :loans="now">
      <HeldUnit
        :loan="loan"
        :sending="sending.includes(loan.id)"
        :style="{ '--i': at }"
        @confirm="confirm([loan])"
      />
    </LoansPaper>
    <LoansPaper v-if="before.length" v-slot="{ loan }" :title="t(`${KEY}.before`)" :loans="before">
      <ReturnedUnit :loan="loan" />
    </LoansPaper>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useToast } from 'vue-toastification'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import RegisterGuide from '@/components/register/RegisterGuide.vue'
import RegisterHead from '@/components/register/RegisterHead.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { loanOf } from '@/features/equipment/lib/custody'
import { useCustodyPapers } from '@/features/equipment/model/composables/useCustodyPapers'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { useRefusal } from '@/features/equipment/model/composables/useRefusal'
import { useOwnEquipmentStore } from '@/features/equipment/model/stores/ownEquipment.store'
import HeldUnit from '@/features/equipment/ui/components/mine/HeldUnit.vue'
import LoansPaper from '@/features/equipment/ui/components/mine/LoansPaper.vue'
import ReturnedUnit from '@/features/equipment/ui/components/mine/ReturnedUnit.vue'
import { longDate } from '@/lib/formats'
import { localName } from '@/lib/names'
import { useAuthStore } from '@/store/auth.store'

/**
 * What the reader has in their hands of the institution's equipment, how
 * long each is theirs, and what they brought back. They say here that they
 * received what was handed to them, and print all of it on a paper for
 * whoever asks them what they hold.
 */
const KEY = 'pages.equipment.mine'
const EMPTY = 'pages.equipment.empty'
const STEPS = ['take', 'due', 'back', 'paper']

const own = useOwnEquipmentStore()
const auth = useAuthStore()
const { t, locale, counted } = useEquipmentWords()
const { busy, saveStatement } = useCustodyPapers()
const toast = useToast()
const sayRefusal = useRefusal()
// Open already, the server is asked whether it still stands.
own.ensureInitialized()

const read = (rows) => rows.map((row) => loanOf(row, { locale: locale.value }))
const now = computed(() => read(own.loans.now))
const before = computed(() => read(own.loans.before))

/** Handed over, and not said to be received yet. */
const waiting = computed(() => now.value.filter((loan) => !loan.confirmed))
/** The ones being said to be, by their ids. */
const sending = ref([])
async function confirm(loans) {
  if (sending.value.length) return
  sending.value = loans.map((loan) => loan.id)
  try {
    await own.confirm(sending.value)
  } catch (error) {
    toast.error(sayRefusal(error))
  } finally {
    sending.value = []
  }
}

const answer = computed(() => {
  if (!own.initialized) return null
  const late = now.value.filter((loan) => loan.overdue).length
  const next = now.value.find((loan) => loan.due)
  if (late) {
    return {
      key: 'late',
      tone: 'held',
      icon: 'bi bi-alarm',
      title: counted(`${KEY}.head.late`, late),
      text: t(`${KEY}.head.lateText`),
    }
  }
  if (waiting.value.length) {
    return {
      key: 'waiting',
      tone: 'held',
      icon: 'bi bi-check2-square',
      title: counted(`${KEY}.head.waiting`, waiting.value.length),
      text: t(`${KEY}.head.waitingText`),
    }
  }
  if (now.value.length) {
    return {
      key: 'held',
      tone: 'quiet',
      icon: 'bi bi-person-check',
      title: counted(`${KEY}.head.held`, now.value.length),
      text: next
        ? t(`${KEY}.head.heldText`, { date: longDate(next.due) })
        : t(`${KEY}.head.heldOpen`),
    }
  }
  return {
    key: 'none',
    tone: 'ready',
    icon: 'bi bi-check-lg',
    title: t(`${KEY}.head.none`),
    text: t(`${KEY}.head.noneText`),
  }
})

const print = () =>
  saveStatement({
    name: localName(auth.user, locale.value),
    number: auth.user.employee_number || auth.user.university_number,
    loans: now.value,
  })
</script>
