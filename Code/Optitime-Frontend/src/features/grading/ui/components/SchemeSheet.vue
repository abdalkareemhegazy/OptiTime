<template>
  <header class="sheet__head">
    <div class="sheet__titles">
      <h2 class="sheet__name">
        {{ localName(scheme) }}
        <span v-if="scheme.is_default" class="ot-badge is-seal is-plain">
          <i class="bi bi-star-fill" aria-hidden="true"></i>{{ t(`${KEY}.default`) }}
        </span>
      </h2>
      <p class="ot-paper__sub">
        {{ t(`${KEY}.passFrom`, { mark: number(scheme.pass_mark) }) }} ·
        {{ t(`${KEY}.topPoints`, { points: points(scheme.max_points) }) }}
      </p>
    </div>
    <div class="sheet__acts">
      <AppButton v-if="can.update.value" icon="bi bi-pencil" @click="emit('edit', part)">
        {{ t(`${KEY}.edit`) }}
      </AppButton>
      <template v-if="!scheme.is_default">
        <AppButton
          v-if="can.update.value"
          icon="bi bi-star"
          variant="quiet"
          @click="emit('ask', 'default')"
        >
          {{ t(`${KEY}.makeDefault`) }}
        </AppButton>
        <AppButton
          v-if="can.delete.value"
          icon="bi bi-trash3"
          variant="danger"
          @click="emit('ask', 'delete')"
        >
          {{ t(`${KEY}.delete`) }}
        </AppButton>
      </template>
    </div>
  </header>

  <div class="sheet__tabs">
    <AppTabs v-model="part" :label="localName(scheme)" :panel-id="panelId" :tabs="tabs" />
  </div>

  <div :id="panelId" class="sheet__part" role="tabpanel">
    <Transition name="ot-swap" mode="out-in">
      <SchemeLetters v-if="part === 'letters'" key="letters" :scheme="scheme">
        <AppButton v-if="room.letters" icon="bi bi-plus-lg" @click="emit('add', 'letters')">
          {{ t(`${KEY}.file.addLetter`) }}
        </AppButton>
      </SchemeLetters>
      <SchemeCodes v-else-if="part === 'codes'" key="codes" :codes="codes">
        <AppButton v-if="room.codes" icon="bi bi-plus-lg" @click="emit('add', 'codes')">
          {{ t(`${KEY}.file.addCode`) }}
        </AppButton>
      </SchemeCodes>
      <SchemePrograms v-else key="programs" :linked="can.programs.value" :scheme="scheme" />
    </Transition>
  </div>
</template>

<script setup>
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppTabs from '@/components/common/AppTabs.vue'
import {
  MAX_CODES,
  MAX_LETTERS,
  codesOf,
  lettersOf,
  points,
} from '@/features/grading/lib/schemeRules'
import SchemeCodes from '@/features/grading/ui/components/SchemeCodes.vue'
import SchemeLetters from '@/features/grading/ui/components/SchemeLetters.vue'
import SchemePrograms from '@/features/grading/ui/components/SchemePrograms.vue'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'

/** One scheme's sheet: what it is called and where passing starts, what may be done to it, and its parts in tabs. */
const KEY = 'pages.gradingSchemes'

const props = defineProps({
  scheme: { type: Object, required: true },
  /** What the person may do, as useSchemes gives it. */
  can: { type: Object, required: true },
})
/** `edit` with the part shown, `add` with the list that gets a new line, `ask` with what is asked. */
const emit = defineEmits(['edit', 'add', 'ask'])
const part = defineModel('part', { type: String, required: true })

const { t } = useI18n()
const panelId = useId()

const letters = computed(() => lettersOf(props.scheme))
const codes = computed(() => codesOf(props.scheme))
/** Whether another letter, or another code, may be added here. */
const room = computed(() => ({
  letters: props.can.update.value && letters.value.length < MAX_LETTERS,
  codes: props.can.update.value && codes.value.length < MAX_CODES,
}))
const tabs = computed(() => [
  { key: 'letters', label: t(`${KEY}.tabs.letters`), count: letters.value.length },
  { key: 'codes', label: t(`${KEY}.tabs.codes`), count: codes.value.length },
  { key: 'programs', label: t(`${KEY}.tabs.programs`), count: props.scheme.programs.length },
])
</script>

<style scoped>
.sheet__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-3) var(--ot-s-5);
  padding: var(--ot-s-5) var(--ot-s-5) var(--ot-s-3);
}

.sheet__titles {
  display: grid;
  gap: var(--ot-s-1);
  min-inline-size: 0;
}

.sheet__name {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-1) var(--ot-s-3);
  margin: 0;
  font-family: var(--ot-font-display);
  font-size: var(--ot-t-lg);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
  overflow-wrap: anywhere;
}

.sheet__acts {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
}

.sheet__tabs {
  padding-inline: var(--ot-s-5);
  border-block-end: 1px solid var(--ot-border-soft);
}

.sheet__part {
  padding: var(--ot-s-5);
}

@container register (max-width: 720px) {
  .sheet__head,
  .sheet__part {
    padding-inline: var(--ot-s-4);
  }

  .sheet__tabs {
    padding-inline: var(--ot-s-2);
  }
}
</style>
