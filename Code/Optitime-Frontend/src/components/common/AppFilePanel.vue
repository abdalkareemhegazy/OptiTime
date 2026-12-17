<template>
  <AppSidePanel
    :open="editor.open"
    wide
    :icon="icon"
    :eyebrow="eyebrow"
    :title="title"
    :close-label="t('common.actions.close')"
    @close="editor.requestClose()"
  >
    <template v-if="$slots.chips" #chips><slot name="chips" /></template>

    <!-- A thing written in one part has no parts to go between. -->
    <template v-if="parts.length > 1" #tools>
      <AppTabs
        v-model="part"
        flush
        :label="t(`${KEY}.parts`)"
        :panel-id="panelId"
        :steps="creating"
        :tabs="tabs"
      />
    </template>

    <div :id="panelId" :role="parts.length > 1 ? 'tabpanel' : undefined">
      <Transition name="ot-swap" mode="out-in">
        <div :key="part"><slot :name="part" /></div>
      </Transition>
    </div>

    <template #foot>
      <AppPanelFoot
        :asking="editor.confirmingDiscard"
        :discard-label="t(`${KEY}.discard`)"
        :error="editor.serverError"
        :keep-label="t(`${KEY}.keepEditing`)"
        :question="t(`${KEY}.discardQuestion`)"
        :unsaved="!creating && editor.dirty ? t(`${KEY}.unsaved`) : ''"
        @discard="editor.discard()"
        @keep="editor.keepEditing()"
      >
        <template #status>
          {{ status }}
        </template>
        <AppButton v-if="creating && at > 0" variant="quiet" @click="go(-1)">
          {{ t(`${KEY}.back`) }}
        </AppButton>
        <AppButton v-else variant="quiet" @click="editor.requestClose()">
          {{ t('common.actions.cancel') }}
        </AppButton>
        <AppButton
          v-if="creating && at < parts.length - 1"
          :arrow="true"
          variant="primary"
          @click="go(1)"
        >
          {{ t(`${KEY}.next`) }}
        </AppButton>
        <AppButton
          v-else
          icon="bi bi-check2"
          :loading="editor.saving"
          variant="primary"
          @click="save"
        >
          {{ editor.saving ? t(`${KEY}.saving`) : creating ? createLabel : t(`${KEY}.save`) }}
        </AppButton>
      </AppPanelFoot>
    </template>
  </AppSidePanel>
</template>

<script setup>
import { computed, nextTick, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppPanelFoot from '@/components/common/AppPanelFoot.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import AppTabs from '@/components/common/AppTabs.vue'

/**
 * The panel a thing is made or changed in, a part at a time: each part a tab,
 * and for a new one a step. A part with something to correct says so on its
 * tab, and saving opens the first of them. Each part is the slot of its name,
 * laid out with the `ot-form` styles.
 */
const KEY = 'common.file'

const props = defineProps({
  /**
   * What edits it: `open`, `mode` ('create' or 'edit'), `errors` by field,
   * `dirty`, `saving`, `serverError`, `confirmingDiscard`, and `requestClose`,
   * `discard`, `keepEditing`, `save`.
   */
  editor: { type: Object, required: true },
  icon: { type: String, required: true },
  eyebrow: { type: String, default: '' },
  title: { type: String, required: true },
  /** @type {Array<{ key: string, label: string }>} */
  parts: { type: Array, required: true },
  /** Which part a field's mistake belongs to. */
  partOf: { type: Function, required: true },
  /** The part to open at. */
  startPart: { type: String, default: '' },
  createLabel: { type: String, required: true },
})

const { t } = useI18n()
const panelId = useId()

const creating = computed(() => props.editor.mode === 'create')
const keys = computed(() => props.parts.map((one) => one.key))
const part = ref(props.parts[0]?.key ?? '')
const at = computed(() => keys.value.indexOf(part.value))

// Each part opens at its top, whatever was scrolled in the one before.
watch(part, () =>
  nextTick(() => document.getElementById(panelId)?.closest('.re__body')?.scrollTo({ top: 0 })),
)
watch(
  () => props.editor.open,
  (open) => {
    if (open) part.value = keys.value.includes(props.startPart) ? props.startPart : keys.value[0]
  },
)

/** Where a new one is up to, by steps; a change, that there is none yet. */
const status = computed(() => {
  if (!creating.value) return t(`${KEY}.noChanges`)
  return props.parts.length > 1
    ? t(`${KEY}.step`, { n: at.value + 1, total: props.parts.length })
    : ''
})

const wrong = computed(() => new Set(Object.keys(props.editor.errors).map(props.partOf)))
const tabs = computed(() =>
  props.parts.map((one) => ({ ...one, wrong: wrong.value.has(one.key) ? t(`${KEY}.wrong`) : '' })),
)

function go(step) {
  part.value = keys.value[Math.max(0, Math.min(keys.value.length - 1, at.value + step))]
}

async function save() {
  await props.editor.save()
  await nextTick()
  const first = keys.value.find((key) => wrong.value.has(key))
  if (first && props.editor.open) part.value = first
}
</script>
