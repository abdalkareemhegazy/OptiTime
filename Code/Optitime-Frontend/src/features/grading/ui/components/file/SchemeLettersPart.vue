<template>
  <div class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.letters`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.lettersHint`) }}</p>
      </header>
      <ScaleBar :lit="editor.at" :pass-mark="editor.draft.pass_mark" :scale="editor.scale" />
      <AppSelectField
        class="pass"
        :error="editor.errors.pass_mark"
        :hint="t(`${KEY}.passHint`)"
        icon="bi bi-check2-circle"
        :label="t(`${KEY}.passMark`)"
        :model-value="String(editor.draft.pass_mark)"
        @update:model-value="editor.setField('pass_mark', Number($event))"
      >
        <option v-if="!standsOnLetter" :value="String(editor.draft.pass_mark)">
          {{ editor.draft.pass_mark }}
        </option>
        <option v-for="row in editor.scale" :key="row.key" :value="String(row.from)">
          {{ t(`${KEY}.passOption`, { letter: isolateCode(row.letter || '?'), mark: row.from }) }}
        </option>
      </AppSelectField>

      <p v-if="editor.errors.letters" class="ot-field__error" role="alert">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ editor.errors.letters }}
      </p>
      <div class="boxes">
        <div class="ot-lines__heads" aria-hidden="true">
          <span>{{ t(`${PAGE}.cols.letter`) }}</span>
          <span>{{ t(`${KEY}.from`) }}</span>
          <span class="is-rest">{{ t(`${PAGE}.cols.words`) }}</span>
          <span>{{ t(`${PAGE}.cols.points`) }}</span>
        </div>
        <TransitionGroup tag="ol" name="ot-list" class="ot-lines">
          <LetterLine
            v-for="(row, index) in editor.draft.letters"
            :key="row.key"
            :editor="editor"
            :index="index"
            :made="made.get(row.key)"
            :row="row"
          />
        </TransitionGroup>
      </div>
      <AppButton
        v-if="!editor.full.letters"
        class="add"
        icon="bi bi-plus-lg"
        @click="editor.addRow('letters')"
      >
        {{ t(`${KEY}.addLetter`) }}
      </AppButton>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import ScaleBar from '@/features/grading/ui/components/ScaleBar.vue'
import LetterLine from '@/features/grading/ui/components/file/LetterLine.vue'
import { isolateCode } from '@/lib/semesters'

/**
 * A scheme's letters: the ruler they make as they are written, the letter
 * passing starts at, and each on its line with where it starts and what it is
 * worth.
 */
const PAGE = 'pages.gradingSchemes'
const KEY = `${PAGE}.file`

const props = defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()

/** What the scale makes of each line: where it ends, whether it passes. */
const made = computed(() => new Map(props.editor.scale.map((row) => [row.key, row])))
const standsOnLetter = computed(() =>
  props.editor.scale.some((row) => row.from === Number(props.editor.draft.pass_mark)),
)
</script>

<style scoped>
.boxes {
  --box: 72px;
}

.pass {
  max-inline-size: 360px;
}

/* On a phone the three boxes share the line, and what they are called goes under them. */
@media (max-width: 480px) {
  .ot-lines__heads,
  .boxes :deep(.ot-line__head) {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .ot-lines__heads > .is-rest {
    display: none;
  }

  .ot-lines__heads > *,
  .boxes :deep(.ot-line__box > .ot-inset) {
    inline-size: auto;
  }

  .boxes :deep(:is(.ot-line__name, .ot-line__box > .ot-field__error)) {
    order: 1;
    grid-column: 1 / -1;
  }
}
</style>
