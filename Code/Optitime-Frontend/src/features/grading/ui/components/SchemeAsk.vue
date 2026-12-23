<template>
  <AppAskDialog
    :open="Boolean(asked)"
    :advice="blocked ? t(`${KEY}.ask.blockedAdvice`) : ''"
    :blocked="blocked"
    :busy="busy"
    :calm="!deleting"
    :cancel-label="t(`common.actions.${blocked ? 'close' : 'cancel'}`)"
    :confirm-icon="deleting ? 'bi bi-trash3' : 'bi bi-star'"
    :confirm-label="blocked ? '' : t(`${KEY}.ask.${said}Yes`)"
    :error="error"
    :facts="facts"
    :icon="deleting ? 'bi bi-trash3' : 'bi bi-star'"
    :name="localName(asked?.scheme)"
    :text="t(`${KEY}.ask.${said}Text`)"
    :title="t(`${KEY}.ask.${said}`)"
    @cancel="emit('cancel')"
    @confirm="emit('confirm')"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'

/**
 * Before a scheme becomes the default, how many programmes follow it from
 * then on; before one is deleted, whether any programme still has it.
 */
const KEY = 'pages.gradingSchemes'

const props = defineProps({
  /** What is asked: `{ what: 'default'|'delete', scheme }`, or nothing. */
  asked: { type: Object, default: null },
  schemes: { type: Array, required: true },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})
const emit = defineEmits(['confirm', 'cancel'])

const { t } = useI18n()

const deleting = computed(() => props.asked?.what === 'delete')
/** The programmes that would move, or that keep it where it is. */
const programs = computed(() => {
  if (!props.asked) return 0
  if (deleting.value) return props.asked.scheme.programs.length
  return props.schemes.flatMap((scheme) => scheme.programs.filter((one) => !one.own)).length
})
const blocked = computed(() => deleting.value && programs.value > 0)
const said = computed(() => (blocked.value ? 'blocked' : deleting.value ? 'delete' : 'default'))
const facts = computed(() =>
  programs.value
    ? [
        {
          icon: 'bi bi-mortarboard',
          label: t(`${KEY}.ask.${deleting.value ? 'has' : 'moves'}`),
          value: number(programs.value),
        },
      ]
    : [],
)
</script>
