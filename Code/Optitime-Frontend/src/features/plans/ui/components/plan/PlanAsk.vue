<template>
  <AppAskDialog
    :busy="actions.busy.value"
    :calm="what !== 'delete'"
    :cancel-label="t('common.actions.cancel')"
    :code="plan?.code ?? ''"
    :confirm-icon="ICONS[what]"
    :confirm-label="what ? t(`${KEY}.${what}.confirm`) : ''"
    :error="actions.error.value"
    :icon="ICONS[what]"
    :name="plan ? localName(plan) : ''"
    :note="note"
    :open="Boolean(what)"
    :text="what ? t(`${KEY}.${what}.text`, { year: plan?.effective_from_year }) : ''"
    thing-icon="bi bi-journals"
    :title="what ? t(`${KEY}.${what}.title`) : ''"
    @cancel="actions.cancel()"
    @confirm="actions.confirm()"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import { localName } from '@/lib/names'

/** Asked before a plan is approved, archived or deleted: what follows from it. */
const KEY = 'pages.plans.ask'
const ICONS = {
  activate: 'bi bi-patch-check',
  archive: 'bi bi-archive',
  delete: 'bi bi-trash3',
  '': '',
}

const props = defineProps({
  plan: { type: Object, default: null },
  /** What usePlanActions returns. */
  actions: { type: Object, required: true },
})

const { t } = useI18n()
const what = computed(() => props.actions.asking.value)
const note = computed(() => {
  const old = props.actions.replaces.value
  return what.value === 'activate' && old ? t(`${KEY}.activate.replaces`, { code: old.code }) : ''
})
</script>
