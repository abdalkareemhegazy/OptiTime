<template>
  <div class="part">
    <CoursePath v-if="tab === 'path'" :course="course" />
    <template v-else>
      <section v-for="list in lists" :key="list.key" class="part__list">
        <h4 v-if="list.title" class="part__title">{{ list.title }}</h4>
        <ul class="ot-lines">
          <li v-for="group in list.groups" :key="group.map((item) => item.course.id).join()">
            <template v-for="(item, at) in group" :key="item.course.id">
              <p v-if="at" class="part__or">{{ t('pages.requirements.or').trim() }}</p>
              <CourseRow
                :course="item.course"
                :note="item.note"
                :still="!map.byId.has(item.course.id)"
                @click="map.byId.has(item.course.id) && choose(item.course.id)"
              />
            </template>
          </li>
        </ul>
      </section>
      <p v-if="said" class="ot-paper__sub">{{ said }}</p>
    </template>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import CoursePath from '@/features/requirements/ui/components/course/CoursePath.vue'
import CourseRow from '@/features/requirements/ui/components/course/CourseRow.vue'
import { isolateCode } from '@/lib/semesters'
import { useCounted } from '@/lib/useCounted'

/**
 * One tab of a course: what it needs at once (all of them; of a group, any
 * one), what it opens at once, or what counts for it; and how much further
 * its path goes.
 */
const KEY = 'pages.requirements.course'
const COURSES = 'pages.requirements.courses'

const props = defineProps({
  course: { type: Object, required: true },
  tab: { type: String, required: true },
})

const { t } = useI18n()
const counted = useCounted()
const { map, choose } = useRequirements()

const asked = (groups) =>
  groups.map((group) =>
    group.map(({ course, grade }) => ({
      course,
      note: grade ? t(`${KEY}.grade`, { grade: isolateCode(grade) }) : '',
    })),
  )

const lists = computed(() => {
  const { needs, withs, opens, equals } = props.course
  return {
    before: [
      { key: 'needs', title: withs.length ? t(`${KEY}.needs`) : '', groups: asked(needs) },
      { key: 'withs', title: t(`${KEY}.withs`), groups: asked(withs) },
    ],
    after: [
      {
        key: 'opens',
        groups: opens.map(({ course, soft }) => [{ course, note: soft ? t(`${KEY}.soft`) : '' }]),
      },
    ],
    equals: [
      {
        key: 'equals',
        groups: equals.map((item) => [
          { course: item, note: t(`${KEY}.equals.${item.direction}`) },
        ]),
      },
    ],
  }[props.tab].filter((list) => list.groups.length)
})

/** What the lists do not show: that there is nothing, or how far it goes on from there. */
const said = computed(() => {
  const { needs, withs, opens, before, after } = props.course
  if (props.tab === 'before') {
    const further = before.size - new Set([...needs, ...withs].flat().map((one) => one.course)).size
    if (!before.size) return t(`${KEY}.needsNothing`)
    return further > 0 ? t(`${KEY}.further`, { courses: counted(COURSES, further) }) : ''
  }
  if (props.tab === 'after') {
    if (!opens.length) return t(`${KEY}.opensNothing`)
    return t(`${KEY}.delays`, { courses: counted(COURSES, after.size) })
  }
  return ''
})
</script>

<style scoped>
.part,
.part__list {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
}

.part__list {
  gap: var(--ot-s-2);
}

.part__title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

/* Any one of these: the word stands on the line between them. */
.part__or {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  margin: 0;
  padding-inline: var(--ot-s-3);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  line-height: 1;
  color: var(--ot-seal);
}

.part__or::after {
  content: '';
  flex: 1;
  border-block-start: 1px dashed var(--ot-border);
}
</style>
