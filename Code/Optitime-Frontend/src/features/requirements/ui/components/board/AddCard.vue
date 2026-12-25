<template>
  <div class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ title }}</h3>
        <p class="ot-form__hint" :class="hint.look" role="status">{{ hint.says }}</p>
      </header>
      <div v-if="canAdd" class="make">
        <AppButton icon="bi bi-plus-lg" @click="board.add()">
          {{ t(`${KEY}.add.fresh`) }}
        </AppButton>
        <AppButton
          v-if="!tie"
          icon="bi bi-clipboard-plus"
          @click="board.askFor(stage, { list: true })"
        >
          {{ t(`${KEY}.paste.open`) }}
        </AppButton>
      </div>
      <component :is="board.sheet.addFields" v-if="board.sheet.addFields && !tie" />
      <CoursePicker :can-add="canAdd" />
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import CoursePicker from '@/features/requirements/ui/components/board/CoursePicker.vue'

/**
 * What to put in a year, or at a place on the free board: courses there are,
 * one press each; a new one; or a whole list, pasted. Asked by a line let go
 * in the open, each is tied to the course the line came from.
 */
const KEY = 'pages.requirements.board'

const props = defineProps({
  /** Whether the person may make a new one. */
  canAdd: { type: Boolean, default: false },
})

const { t } = useI18n()
const { stageOf, counted } = useRequirementWords()
const board = useBoard()

/** Where it is asked for, kept while the card goes. */
const { stage, tie, puts } = board.adding
const title = computed(() => {
  if (!tie) return board.free ? t(`${KEY}.add.title`) : t(`${KEY}.addTo`, { year: stageOf(stage) })
  return t(`${KEY}.add.tied.${board.pen}.${tie.way}`, { course: board.nameOf(tie.id) })
})
/** What there is to do; then how many were put; and before anything else, those that still need a line. */
const hint = computed(() => {
  const loose = board.loose.length
  if (loose) return { look: 'is-loose', says: counted(`${KEY}.loose`, loose) }
  if (puts.size) return { look: 'is-done', says: counted(`${KEY}.add.put`, puts.size) }
  return { look: '', says: t(`${KEY}.add.${props.canAdd ? 'hint' : 'hintOnly'}`) }
})
</script>

<style scoped>
.is-done,
.is-loose {
  font-weight: 600;
  color: var(--ot-success);
}

.is-loose {
  color: var(--ot-seal);
}

.make {
  display: flex;
  gap: var(--ot-s-2);
}

.make > * {
  flex: 1;
}

/* On a short screen the list begins sooner. */
@media (min-width: 901px) and (max-height: 760px) {
  .ot-form__hint:not(.is-done, .is-loose) {
    display: none;
  }
}
</style>
