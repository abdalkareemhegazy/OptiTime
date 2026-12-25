<template>
  <CoursePickList
    :title="
      editor.requirementPicker.group === 'new'
        ? t(`${R}.pickingNew`)
        : t(`${R}.pickingFor`, { n: editor.requirementPicker.group + 1 })
    "
    :query="editor.requirementPicker.query"
    :choices="choices"
    :search-label="t(`${R}.search`)"
    :done-label="t(`${R}.closePicker`)"
    :empty-label="t(`${R}.noMatch`)"
    @toggle="editor.toggleRequirement($event)"
    @query="editor.setRequirementQuery($event)"
    @close="editor.closeRequirementPicker()"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import CoursePickList from '@/features/courses/ui/components/CoursePickList.vue'

/**
 * The courses one requirement can take, opened where that requirement is:
 * under its card for an alternative, under the list for a new one.
 */
const props = defineProps({
  /** The course editor's state (useCourseEditor). */
  editor: { type: Object, required: true },
  /** prerequisites | corequisites */
  kind: { type: String, required: true },
})

const R = 'pages.coursesManagement.editor.requirements'

const { t } = useI18n()

function tagOf(choice) {
  switch (choice.reason) {
    case 'inGroup':
      return t(`${R}.tags.inGroup`, { n: choice.groupNumber })
    case 'otherKind':
      return t(
        props.kind === 'prerequisites' ? `${R}.tags.isCorequisite` : `${R}.tags.isPrerequisite`,
      )
    case 'equivalent':
      return t(`${R}.tags.equivalent`)
    case 'archived':
      return t(`${R}.tags.archived`)
    case 'loop':
      return t(`${R}.tags.loop`)
    default:
      return ''
  }
}

function whyBlocked(choice) {
  switch (choice.reason) {
    case 'inGroup':
      return t(`${R}.why.inGroup`, { n: choice.groupNumber })
    case 'otherKind':
      return t(`${R}.why.otherKind`)
    case 'equivalent':
      return t(`${R}.why.equivalent`)
    case 'archived':
      return t(`${R}.why.archived`)
    case 'loop':
      return t(
        props.kind === 'prerequisites' ? `${R}.why.loopPrerequisite` : `${R}.why.loopCorequisite`,
      )
    case 'full':
      return t(`${R}.why.full`, { count: props.editor.maxPerGroup })
    default:
      return ''
  }
}

const choices = computed(() =>
  props.editor.requirementChoices.map((choice) => ({
    ...choice,
    tag: choice.reason && choice.reason !== 'full' ? tagOf(choice) : '',
    tone: choice.reason === 'loop' ? 'hard' : 'muted',
    why: whyBlocked(choice),
  })),
)
</script>
