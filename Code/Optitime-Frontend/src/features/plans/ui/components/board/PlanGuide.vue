<template>
  <div class="guide">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groupsHint`) }}</p>
      </header>
      <ul class="ot-lines">
        <li v-for="group in board.groups" :key="group.key">
          <button type="button" class="group" @click="board.choose(`group:${group.key}`)">
            <span class="group__name">{{ localName(group) || t(`${KEY}.unnamed`) }}</span>
            <span class="group__hours" :class="{ 'is-short': board.held(group.key) < group.min }">
              {{
                groupHolds(
                  { required: board.isRequired(group), min: Number(group.min) || 0 },
                  board.held(group.key),
                )
              }}
            </span>
          </button>
        </li>
      </ul>
      <AppButton class="group__new" icon="bi bi-plus-lg" @click="board.addGroup()">
        {{ t(`${KEY}.newGroup`) }}
      </AppButton>
    </section>
    <DrawGuide :can-add="canAdd" />
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import DrawGuide from '@/features/requirements/ui/components/board/DrawGuide.vue'
import { localName } from '@/lib/names'
import { usePlanWords } from '@/features/plans/model/composables/usePlanWords'

/** Beside a plan being drawn, before anything is chosen: its groups, each with what it holds and asks, then how to draw. */
const KEY = 'pages.plans.board'

defineProps({ canAdd: { type: Boolean, default: false } })

const { t } = useI18n()
const { groupHolds } = usePlanWords()
const board = useBoard()
</script>

<style scoped>
.guide {
  display: grid;
  gap: var(--ot-s-5);
}

/* Its name on a line of its own, and under it what it holds. */
.group {
  display: grid;
  gap: var(--ot-s-half);
  inline-size: 100%;
  padding: var(--ot-s-2) var(--ot-s-3);
  border: 0;
  border-radius: var(--ot-r-sm);
  background: transparent;
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition: background-color var(--ot-d-fast) var(--ot-ease);
}

.group:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.group__name {
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.group__hours {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.group__hours.is-short {
  font-weight: 600;
  color: var(--ot-danger);
}

.group__new {
  justify-self: start;
}

@media (hover: hover) and (pointer: fine) {
  .group:hover {
    background: var(--ot-brand-50);
  }
}
</style>
