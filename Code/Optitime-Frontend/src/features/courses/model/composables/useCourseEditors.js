import { computed, ref, shallowRef } from 'vue'
import { coursesService } from '@/features/courses/api/courses.service'
import { useCourseEditor } from '@/features/courses/model/composables/useCourseEditor'
import { useSyllabusEditor } from '@/features/courses/model/composables/useSyllabusEditor'
import { useComponentsEditor } from '@/features/exams/model/composables/useComponentsEditor'

/**
 * The panels a course opens from the register: the course itself, its
 * syllabus, and its usual grade components, each from the card or from the
 * course's own panel.
 */
export function useCourseEditors(register) {
  const { store, can, courses, faculties, departmentIndex, teacherIndex } = register

  const editor = useCourseEditor({
    courses,
    faculties,
    departmentIndex,
    teacherIndex,
    canUpdate: can.update,
  })

  /* ---- Its syllabus ------------------------------------------------------------------------ */

  const syllabus = useSyllabusEditor({
    canEdit: can.update,
    courses,
    onSaved: (id, topics) =>
      store.setTopicStats(
        id,
        topics.length,
        topics.reduce((most, topic) => Math.max(most, Number(topic.week_no) || 0), 0),
      ),
  })

  /** The open course's syllabus as saved: how many topics, and the last week. */
  const syllabusFigures = computed(() => {
    const row = courses.value.find((item) => item.id === editor.view?.id)
    return { count: row?.topics_count || 0, lastWeek: row?.topics_last_week || 0 }
  })

  const said = (view) => ({ id: view.id, code: view.code, name: view.name })

  /* ---- Its usual grade components ---------------------------------------------------------- */

  const componentsOf = shallowRef(null)
  const componentsId = () => componentsOf.value?.id ?? ''

  /** The same panel as the exams pages, on the course's usual set: no marks, no terms. */
  const components = useComponentsEditor({
    canEdit: can.components,
    onSaved: () => {
      if (editor.open && editor.view?.id === componentsId()) editor.loadTemplate(componentsId())
    },
    source: {
      mode: 'course',
      async load() {
        const data = await coursesService.getAssessmentTemplate(componentsId())
        return {
          components: data?.components ?? [],
          course_has_template: Boolean(data?.has_template),
          sections: [],
        }
      },
      async save({ items }) {
        // The course's set is replaced whole; its rows' ids are not asked back.
        const data = await coursesService.saveAssessmentTemplate(
          componentsId(),
          items.map((item) => ({ ...item, id: undefined })),
        )
        store.setTemplateCount(componentsId(), data?.components?.length ?? 0)
        return data
      },
      async clear() {
        const data = await coursesService.clearAssessmentTemplate(componentsId())
        store.setTemplateCount(componentsId(), 0)
        return data
      },
    },
  })

  /** The part of the course's file to open: the one the details asked to mend. */
  const startPart = ref('card')

  return {
    editor,
    startPart,
    syllabus,
    syllabusFigures,
    components,
    componentsOf,
    /** A new course. */
    create() {
      startPart.value = 'card'
      editor.openCreate()
    },
    /** The course's file, at the part asked for: its card, its sections, its requirements. */
    edit(view, part = 'card') {
      startPart.value = part
      editor.openCourse(view)
    },
    // From the panel of a course not saved yet, there is nothing to open.
    openSyllabus: (view) => view && syllabus.open(said(view)),
    openComponents(view) {
      if (!view) return
      componentsOf.value = said(view)
      components.open()
    },
  }
}
