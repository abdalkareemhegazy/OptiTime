<template>
  <div class="ot-page">
    <RegisterHead :answer="answer">
      <template #line>
        <i class="bi bi-award" aria-hidden="true"></i>
        <span>{{ t(`${KEY}.line`) }}</span>
      </template>
      <template #actions>
        <div class="ot-presses">
          <SchemesGuide />
          <AppButton
            v-if="can.create.value && open"
            icon="bi bi-plus-lg"
            variant="primary"
            @click="editor.create(open)"
          >
            {{ t(`${KEY}.new`) }}
          </AppButton>
        </div>
      </template>
    </RegisterHead>

    <div class="ot-register">
      <FolderTabs
        v-if="open"
        :chosen="open.id"
        :label="t(`${KEY}.title`)"
        :tabs="tabs"
        @pick="pick"
      />
      <section class="ot-paper" :aria-label="open ? localName(open) : t(`${KEY}.title`)">
        <RegisterWait v-if="!initialized" :rows="6" />
        <AppEmpty
          v-else-if="!open"
          :error="loadError"
          :icon="loadError ? 'bi bi-wifi-off' : 'bi bi-award'"
          :text="t(`${KEY}.empty.${loadError ? 'errorText' : 'noneText'}`)"
          :title="t(`${KEY}.empty.${loadError ? 'errorTitle' : 'noneTitle'}`)"
        >
          <AppButton icon="bi bi-arrow-clockwise" :loading="loading" @click="refresh()">
            {{ t(`${KEY}.empty.retry`) }}
          </AppButton>
        </AppEmpty>
        <SchemeSheet
          v-else
          :key="open.id"
          v-model:part="part"
          :can="can"
          :scheme="open"
          @add="editor.add(open, $event)"
          @ask="ask($event, open)"
          @edit="editor.edit(open, $event)"
        />
      </section>
    </div>
  </div>

  <SchemeFile :editor="editor" />
  <SchemeAsk
    :asked="asked"
    :busy="busy"
    :error="refusal"
    :schemes="schemes"
    @cancel="cancel"
    @confirm="confirm"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import FolderTabs from '@/components/register/FolderTabs.vue'
import RegisterHead from '@/components/register/RegisterHead.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { points } from '@/features/grading/lib/schemeRules'
import { useSchemeEditor } from '@/features/grading/model/composables/useSchemeEditor'
import { useSchemes } from '@/features/grading/model/composables/useSchemes'
import SchemeAsk from '@/features/grading/ui/components/SchemeAsk.vue'
import SchemeSheet from '@/features/grading/ui/components/SchemeSheet.vue'
import SchemesGuide from '@/features/grading/ui/components/SchemesGuide.vue'
import SchemeFile from '@/features/grading/ui/components/file/SchemeFile.vue'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/**
 * The grading schemes: what letter a mark earns, what it is worth and where
 * passing starts. A divider for each scheme; on its sheet the letters, on a
 * scale a mark can be tried on, the codes no mark reaches, and the programmes
 * that follow it.
 */
const KEY = 'pages.gradingSchemes'

const { t } = useI18n()
const counted = useCounted()

const {
  can,
  schemes,
  initialized,
  loading,
  loadError,
  refresh,
  open,
  part,
  pick,
  saved,
  asked,
  busy,
  refusal,
  ask,
  confirm,
  cancel,
} = useSchemes()
const editor = useSchemeEditor({ onSaved: saved })

const tabs = computed(() =>
  schemes.value.map((scheme) => ({
    id: scheme.id,
    name: localName(scheme),
    color: scheme.is_default ? '' : 'var(--ot-brand-500)',
    count: scheme.programs.length,
  })),
)

/** Who follows what: one scheme for all, or how many programmes have their own. */
const answer = computed(() => {
  if (!initialized.value) return null
  const standard = schemes.value.find((scheme) => scheme.is_default)
  if (!standard) {
    return {
      key: 'none',
      tone: 'quiet',
      icon: 'bi bi-award',
      title: t(`${KEY}.empty.noneTitle`),
      text: t(`${KEY}.empty.noneText`),
    }
  }
  const own = schemes.value.flatMap((scheme) => scheme.programs.filter((one) => one.own)).length
  const said = {
    name: localName(standard),
    mark: number(standard.pass_mark),
    points: points(standard.max_points),
  }
  return {
    key: `${standard.id} ${own}`,
    tone: 'ready',
    icon: 'bi bi-award',
    title: own ? counted(`${KEY}.head.own`, own) : t(`${KEY}.head.one`),
    text: t(`${KEY}.head.${own ? 'ownText' : 'oneText'}`, said),
  }
})
</script>
