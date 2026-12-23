<template>
  <AppAskDialog
    :open="Boolean(view)"
    :blocked="blocked"
    :icon="blocked ? 'bi bi-mortarboard' : 'bi bi-trash3'"
    :title="t(`${KEY}.${blocked ? 'blockedTitle' : 'title'}`)"
    :name="view?.name"
    :code="view?.code"
    :text="t(`${KEY}.${blocked ? 'blockedText' : 'text'}`)"
    :facts="facts"
    :advice="closable ? t(`${KEY}.closeAdvice`) : ''"
    :busy="busy"
    :error="error"
    :cancel-label="t(`common.actions.${blocked ? 'close' : 'cancel'}`)"
    :confirm-label="t(`${KEY}.confirm`)"
    @cancel="emit('cancel')"
    @confirm="emit('confirm')"
  >
    <template v-if="closable" #instead>
      <AppButton
        icon="bi bi-slash-circle"
        :loading="busy"
        variant="primary"
        @click="emit('close-instead')"
      >
        {{ t('pages.programs.details.close') }}
      </AppButton>
    </template>
  </AppAskDialog>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import AppButton from '@/components/common/AppButton.vue'
import { number } from '@/lib/formats'

/** Before a programme is deleted: one with students or study plans stays, and may be closed instead. */
const KEY = 'pages.programs.deleteDialog'

const props = defineProps({
  /** The programme to delete; open while it is set. */
  view: { type: Object, default: null },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
  canClose: { type: Boolean, default: false },
})
const emit = defineEmits(['confirm', 'cancel', 'close-instead'])

const { t } = useI18n()

const facts = computed(() =>
  [
    { icon: 'bi bi-people', label: t(`${KEY}.students`), count: props.view?.students },
    { icon: 'bi bi-journals', label: t(`${KEY}.plans`), count: props.view?.plans.length },
  ]
    .filter((fact) => fact.count)
    .map((fact) => ({ ...fact, value: number(fact.count) })),
)
const blocked = computed(() => facts.value.length > 0)
const closable = computed(() => blocked.value && props.view.isOpen && props.canClose)
</script>
