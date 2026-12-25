<template>
  <div class="picker">
    <RegisterBar
      ref="bar"
      v-model:q="shown.q"
      v-model:sort="shown.sort"
      class="picker__bar"
      :chips="chips"
      close
      :facets="facets"
      :placeholder="t(`${KEY}.add.search`)"
      :shown="counted('pages.requirements.courses', visible.length, { zero: true })"
      :sorts="sorts"
      @clear="clear"
      @enter="takeFirst"
      @pick="pick"
      @remove="shown[$event] = ''"
    >
      <template #place>
        <select
          v-model="shown.department"
          class="ot-input picker__place"
          :aria-label="t(`${KEY}.add.placeLabel`)"
        >
          <GroupedOptions :groups="places" />
        </select>
      </template>
    </RegisterBar>

    <p v-if="!board.elsewhere" class="ot-skeleton picker__wait"></p>
    <section v-for="group in seen" :key="group.key">
      <h4 class="picker__head">{{ group.says }}</h4>
      <ul class="picker__rows">
        <li v-for="row in group.rows" :key="row.id">
          <CourseRow :course="row" :mark="markOf(row)" :note="noteOf(row)" @click="press(row)" />
        </li>
      </ul>
    </section>
    <span v-if="left > 0" ref="end" class="picker__end"></span>

    <div v-if="board.elsewhere && none" class="picker__none">
      <p v-if="none.says">{{ none.says }}</p>
      <AppButton
        v-if="none.beyond"
        icon="bi bi-search"
        size="small"
        variant="primary"
        @click="widen"
      >
        {{ t(`${KEY}.add.widen`) }}
      </AppButton>
      <AppButton
        v-if="canAdd && named"
        icon="bi bi-plus-lg"
        size="small"
        :variant="none.unknown ? 'primary' : 'ghost'"
        @click="board.add(named)"
      >
        {{ t(`${KEY}.add.named`, { name: shown.q.trim() }) }}
      </AppButton>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import RegisterBar from '@/components/register/RegisterBar.vue'
import { useCoursePicker } from '@/features/requirements/model/composables/useCoursePicker'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import CourseRow from '@/features/requirements/ui/components/course/CourseRow.vue'
import { codeText } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'
import { useInSight } from '@/lib/useInSight'
import { hasMouse } from '@/lib/useMedia'

/**
 * The courses there are, to be put on the board one press each: narrowed as a
 * register is, by words, department, year, kind and hours. One that was put is
 * marked, and pressed again it is taken back. What is looked for and cannot be
 * put is shown where it is, for it not to be made a second time.
 */
const KEY = 'pages.requirements.board'
/** As many more as are read before the end of them comes into sight. */
const MORE = 40

defineProps({
  /** Whether the person may make a new one. */
  canAdd: { type: Boolean, default: false },
})

const { t } = useI18n()
const counted = useCounted()
const board = useBoard()
const picker = useCoursePicker()
const { shown, clear, pick, widen, visible, groups, none, places } = picker
const { facets, chips, sorts, noteOf, markOf, press } = picker

const bar = ref(null)
// By touch, the keyboard would come up over the list.
onMounted(() => hasMouse() && bar.value.begin())

/* ---- As many as are read ---- */

const most = ref(MORE)
watch(
  () => JSON.stringify(shown),
  () => (most.value = MORE),
)
const seen = computed(() => {
  let room = most.value
  return groups.value
    .map((group) => {
      const rows = group.rows.slice(0, room)
      room -= rows.length
      return { ...group, rows }
    })
    .filter((group) => group.rows.length)
})
const all = computed(() => groups.value.flatMap((group) => group.rows))
const left = computed(() => all.value.length - most.value)
const end = ref(null)
useInSight(end, () => (most.value += MORE))

/** The first that is not on the board yet; what was written gives way to the next words. */
function takeFirst() {
  const first = all.value.find((row) => markOf(row) === 'add')
  if (!first) return
  press(first)
  bar.value.begin()
}

/** What was looked for and not found is what the new one is called. */
const named = computed(() => {
  const words = shown.q.trim()
  if (!words) return null
  if (/[؀-ۿ]/.test(words)) return { name_ar: words }
  return /\d/.test(words) ? { code: codeText(words) } : { name_en: words }
})
</script>

<style scoped>
.picker {
  container: register / inline-size;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  overflow: clip;
}

.picker__bar {
  background: var(--ot-surface);
}

.picker__place {
  flex: 1 1 100%;
}

.picker__wait {
  --h: var(--ot-s-20);

  margin: var(--ot-s-4);
}

.picker__head {
  margin: 0;
  padding: var(--ot-s-2) var(--ot-s-4);
  border-block-end: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.picker__rows {
  margin: 0;
  padding: 0;
  list-style: none;
}

.picker__rows > li {
  border-block-end: 1px solid var(--ot-border-soft);
}

.picker > section:last-child li:last-child {
  border-block-end: 0;
}

.picker__end {
  display: block;
  block-size: 1px;
}

.picker__none {
  display: grid;
  justify-items: center;
  gap: var(--ot-s-3);
  padding: var(--ot-s-6) var(--ot-s-4);
  text-align: center;
}

.picker__none p {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

/* What the list is asked stays in sight while it is read, where there is room for both. */
@media (min-width: 901px) and (min-height: 700px) {
  .picker__bar {
    position: sticky;
    inset-block-start: calc(var(--ot-s-5) * -1);
    z-index: 1;
  }
}
</style>
