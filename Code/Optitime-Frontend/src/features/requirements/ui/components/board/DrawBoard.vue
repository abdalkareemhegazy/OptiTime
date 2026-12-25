<template>
  <Teleport to="body">
    <Transition name="board" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="board.isOpen"
        ref="layer"
        class="board"
        :class="{ 'is-asking': board.adding && !board.chosen }"
        role="dialog"
        aria-modal="true"
        :aria-label="title"
        tabindex="-1"
        :style="{ '--pen': `var(--pen-${board.pen})` }"
        @keydown="onKey"
        @keydown.tab="trapTab"
      >
        <header class="board__bar">
          <h2 class="board__title">{{ title }}</h2>
          <AppSegments v-model="ways" :label="t(`${KEY}.ways.label`)" :options="WAYS" />
          <PenPicker v-model="board.pen" />
          <div class="board__tools">
            <AppButton
              v-for="tool in tools"
              :key="tool.key"
              :disabled="tool.off"
              :icon="tool.icon"
              size="small"
              :title="t(boardKey(`toolHints.${tool.key}`))"
              variant="quiet"
              @click="tool.act()"
            >
              {{ t(`${KEY}.tools.${tool.key}`) }}
            </AppButton>
          </div>
        </header>

        <DrawMap ref="paper" :whole="whole" />

        <aside class="board__aside" :aria-label="t(`${KEY}.aside`)">
          <div ref="card" class="board__card">
            <AppButton
              v-if="board.chosen || board.adding"
              class="board__back"
              icon="bi bi-arrow-right ot-btn__back"
              size="small"
              variant="quiet"
              @click="board.back()"
            >
              {{ t(`${KEY}.back`) }}
            </AppButton>
            <Transition name="ot-swap" mode="out-in" @enter="card.scrollTop = 0">
              <LineCard v-if="tie" :key="tie.key" :tie="tie" />
              <component
                :is="sheetCard.is"
                v-else-if="sheetCard"
                :key="board.chosen"
                v-bind="sheetCard.props"
              />
              <NewCourseCard v-else-if="course?.fresh" :key="`new ${course.id}`" :course="course" />
              <CourseCard v-else-if="course" :key="course.id" :course="course" />
              <PasteCard v-else-if="board.adding?.list" :key="`list ${board.adding.turn}`" />
              <AddCard
                v-else-if="board.adding"
                :key="`add ${board.adding.turn}`"
                :can-add="can.add"
              />
              <component
                :is="board.sheet.guide ?? DrawGuide"
                v-else
                key="guide"
                :can-add="can.add"
              />
            </Transition>
          </div>
          <footer class="board__foot">
            <AppPanelFoot
              :asking="board.asking"
              :discard-label="t('common.file.discard')"
              :error="board.error"
              :keep-label="t('common.file.keepEditing')"
              :question="t('common.file.discardQuestion')"
              :unsaved="board.changes.length ? counted(`${KEY}.unsaved`, board.changes.length) : ''"
              @discard="board.discard()"
              @keep="board.keep()"
            >
              <template #status>{{ t('common.file.noChanges') }}</template>
              <AppButton variant="quiet" @click="board.requestClose()">
                {{ t('common.actions.cancel') }}
              </AppButton>
              <AppButton
                v-if="board.stale"
                icon="bi bi-arrow-clockwise"
                :loading="board.saving"
                variant="primary"
                @click="board.renew()"
              >
                {{ t(`${KEY}.renew`) }}
              </AppButton>
              <AppButton
                v-else
                icon="bi bi-check2"
                :loading="board.saving"
                variant="primary"
                @click="board.save()"
              >
                {{ t(`${KEY}.save`) }}
              </AppButton>
            </AppPanelFoot>
          </footer>
        </aside>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup>
import { computed, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { onBeforeRouteLeave } from 'vue-router'
import AppButton from '@/components/common/AppButton.vue'
import AppPanelFoot from '@/components/common/AppPanelFoot.vue'
import AppSegments from '@/components/common/AppSegments.vue'
import { PENS } from '@/features/requirements/lib/drawing'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import AddCard from '@/features/requirements/ui/components/board/AddCard.vue'
import CourseCard from '@/features/requirements/ui/components/board/CourseCard.vue'
import DrawGuide from '@/features/requirements/ui/components/board/DrawGuide.vue'
import DrawMap from '@/features/requirements/ui/components/board/DrawMap.vue'
import LineCard from '@/features/requirements/ui/components/board/LineCard.vue'
import NewCourseCard from '@/features/requirements/ui/components/board/NewCourseCard.vue'
import PasteCard from '@/features/requirements/ui/components/board/PasteCard.vue'
import PenPicker from '@/features/requirements/ui/components/board/PenPicker.vue'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import { usePanelFocus } from '@/lib/usePanelFocus'

/**
 * The drawing board, over the whole page: a department's courses in their
 * years, and the requirements between them drawn by hand. The pens and the
 * tools above, the paper, and beside it the card of what is chosen and the
 * press that saves it all.
 */
const KEY = 'pages.requirements.board'
const WRITING = 'input, textarea, select, [contenteditable="true"]'

defineProps({
  title: { type: String, required: true },
  /** What may be done on this map, as the server says. */
  can: { type: Object, required: true },
})

const { t } = useI18n()
const { counted, boardKey } = useRequirementWords()
const board = useBoard()

const tie = computed(() =>
  [...board.drawing.lines, ...board.drawing.pairs].find((one) => one.key === board.chosen),
)
const course = computed(() => board.drawing.courses.get(board.chosen))
/** The card of something only this sheet has, a plan's group. */
const sheetCard = computed(() => board.sheet.cardOf?.(board.chosen) ?? null)
/** With its years, or freely until they are known. */
const ways = computed({
  get: () => (board.free ? 'free' : 'years'),
  set: (way) => (board.free = way === 'free'),
})
const WAYS = computed(() => [
  { value: 'years', label: t(boardKey('ways.years')), icon: 'bi bi-layout-three-columns' },
  { value: 'free', label: t(`${KEY}.ways.free`), icon: 'bi bi-vector-pen' },
])

/** Small enough for all of it to be in sight. */
const whole = ref(false)
const tools = computed(() => [
  {
    key: 'undo',
    icon: 'bi bi-arrow-counterclockwise',
    off: !board.canUndo,
    act: () => board.undo(),
  },
  { key: 'redo', icon: 'bi bi-arrow-clockwise', off: !board.canRedo, act: () => board.redo() },
  { key: 'tidy', icon: 'bi bi-magic', off: false, act: () => board.tidy() },
  {
    key: whole.value ? 'near' : 'whole',
    icon: whole.value ? 'bi bi-zoom-in' : 'bi bi-arrows-angle-contract',
    off: false,
    act: () => (whole.value = !whole.value),
  },
])

/* ---- The keyboard ---- */

const card = ref(null)
const layer = ref(null)
const paper = ref(null)
const { focusFirst, restoreFocus, trapTab } = usePanelFocus(layer, () => board.isOpen)

function onKey(event) {
  if (event.key === 'Escape') {
    event.stopPropagation()
    if (paper.value.cancel()) return
    if (board.chosen || board.adding) board.back()
    else board.requestClose()
    return
  }
  if (event.target.closest(WRITING)) return
  const held = event.ctrlKey || event.metaKey
  if (held && event.code === 'KeyZ') (event.shiftKey ? board.redo : board.undo)()
  else if (held && event.code === 'KeyY') board.redo()
  else if (['Delete', 'Backspace'].includes(event.key) && tie.value) board.erase()
  else if (!held && PENS[Number(event.key) - 1]) board.pen = PENS[Number(event.key) - 1]
  else return
  event.preventDefault()
}

/* ---- What is drawn is not lost by leaving ---- */

const unsaved = () => board.isOpen && board.changes.length > 0
onBeforeRouteLeave(() => {
  if (!unsaved()) return true
  board.requestClose()
  return false
})
const warn = (event) => unsaved() && event.preventDefault()
window.addEventListener('beforeunload', warn)
onBeforeUnmount(() => window.removeEventListener('beforeunload', warn))
</script>

<style scoped>
.board {
  /* What a line says, in its ink. */
  --pen-needs: var(--ot-brand-600);
  --pen-with: var(--ot-violet);
  --pen-equals: var(--ot-emerald);

  position: fixed;
  inset: 0;
  z-index: 1100;
  display: grid;
  grid-template: auto minmax(0, 1fr) / minmax(0, 1fr) 344px;
  background: var(--ot-bg);
  outline: none;
}

.board__bar {
  grid-column: 1 / -1;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2) var(--ot-s-5);
  padding: var(--ot-s-3) var(--ot-s-5);
  border-block-end: 1px solid var(--ot-border);
  background: var(--ot-surface);
}

.board__title {
  margin: 0;
  margin-inline-end: auto;
  font-family: var(--ot-font-display);
  font-size: var(--ot-t-md);
  font-weight: 700;
}

.board__tools {
  display: flex;
  gap: var(--ot-s-1);
}

.board__aside {
  display: grid;
  grid-template-rows: minmax(0, 1fr) auto;
  min-block-size: 0;
  border-inline-start: 1px solid var(--ot-border);
  background: var(--ot-surface);
}

.board__card {
  padding: var(--ot-s-5);
  overflow-y: auto;
  overscroll-behavior: contain;
}

.board__back {
  margin-block: calc(var(--ot-s-3) * -1) var(--ot-s-2);
  margin-inline-start: calc(var(--ot-s-3) * -1);
}

.board__foot {
  padding: var(--ot-s-3) var(--ot-s-5);
  border-block-start: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

/* ---- Coming and going: the paper is laid over the page ---- */

.board-enter-active,
.board-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-slow) var(--ot-ease-drawer);
}

.board-enter-from,
.board-leave-to {
  opacity: 0;
  transform: translateY(var(--ot-s-6)) scale(0.985);
}

@media (max-width: 900px) {
  .board {
    grid-template: auto minmax(0, 1fr) 42dvh / minmax(0, 1fr);
    transition: grid-template-rows var(--ot-d-slow) var(--ot-ease-drawer);
  }

  /* There is more to read of what there is to add than of the board. */
  .board.is-asking {
    grid-template-rows: auto minmax(0, 1fr) 68dvh;
  }

  .board__aside {
    border-block-start: 1px solid var(--ot-border);
    border-inline-start: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .board-enter-from,
  .board-leave-to {
    transform: none;
  }
}
</style>
