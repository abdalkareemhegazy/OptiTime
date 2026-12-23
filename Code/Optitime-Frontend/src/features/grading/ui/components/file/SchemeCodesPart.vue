<template>
  <div class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.codes`) }}</h3>
        <p class="ot-form__hint">{{ t('pages.gradingSchemes.codesHint') }}</p>
      </header>
      <div v-if="editor.draft.codes.length" class="boxes">
        <div class="ot-lines__heads" aria-hidden="true">
          <span>{{ t('pages.gradingSchemes.cols.code') }}</span>
          <span class="is-rest">{{ t('pages.gradingSchemes.cols.meaning') }}</span>
        </div>
        <TransitionGroup tag="ol" name="ot-list" class="ot-lines">
          <CodeLine
            v-for="(row, index) in editor.draft.codes"
            :key="row.key"
            :editor="editor"
            :index="index"
            :row="row"
          />
        </TransitionGroup>
      </div>
      <AppButton
        v-if="!editor.full.codes"
        class="add"
        icon="bi bi-plus-lg"
        @click="editor.addRow('codes')"
      >
        {{ t(`${KEY}.addCode`) }}
      </AppButton>
    </section>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import CodeLine from '@/features/grading/ui/components/file/CodeLine.vue'

/** The codes no mark reaches: withdrawn, incomplete, exempt. */
const KEY = 'pages.gradingSchemes.file'

defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()
</script>

<style scoped>
.boxes {
  --box: 72px;
}

.add {
  justify-self: start;
}
</style>
