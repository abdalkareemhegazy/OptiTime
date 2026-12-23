<template>
  <div class="ot-about">
    <p v-for="lack in view.lacks" :key="lack" class="ot-note is-danger">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ t(`${KEY}.lacks.${lack}`) }}
    </p>

    <dl class="ot-facts">
      <div
        v-for="(fact, index) in facts"
        :key="fact.label"
        class="ot-facts__item"
        :style="{ '--i': index }"
      >
        <dt>{{ fact.label }}</dt>
        <dd>{{ fact.value }}</dd>
      </div>
    </dl>

    <!-- Rarely done, under what the programme is. -->
    <div v-if="can.update.value || can.delete.value" class="ot-about__more">
      <AppButton
        v-if="can.update.value"
        :icon="view.isOpen ? 'bi bi-slash-circle' : 'bi bi-arrow-counterclockwise'"
        :loading="desk.busy.value === view.id"
        variant="quiet"
        @click="desk.setOpen(view, !view.isOpen)"
      >
        {{ t(`${KEY}.${view.isOpen ? 'close' : 'reopen'}`) }}
      </AppButton>
      <AppButton
        v-if="can.delete.value"
        icon="bi bi-trash3"
        variant="danger"
        @click="desk.askDelete(view)"
      >
        {{ t(`${KEY}.delete`) }}
      </AppButton>
      <p v-if="can.update.value && view.isOpen" class="ot-about__hint">
        {{ t(`${KEY}.closeHint`) }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { useProgramDesk } from '@/features/programs/model/composables/useProgramActions'
import { usePrograms } from '@/features/programs/model/composables/useProgramRegister'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/** What a programme is and takes, a line each, with what an open one lacks said first. */
const PAGE = 'pages.programs'
const KEY = `${PAGE}.details`

const props = defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const counted = useCounted()
const { can } = usePrograms()
const desk = useProgramDesk()

/** "8 فصول (4 سنوات)". */
const span = (semesters, years) =>
  t(`${KEY}.span`, {
    semesters: counted(`${PAGE}.semesters`, semesters),
    years: counted(`${PAGE}.years`, years),
  })

const facts = computed(() => {
  const { view } = props
  const scheme = localName(view.scheme)
  return [
    [t(`${PAGE}.facts.degree`), t(`${PAGE}.degree.${view.degree}`)],
    [t(`${PAGE}.facts.department`), `${view.departmentName} · ${view.facultyName}`],
    [t(`${PAGE}.facts.hours`), counted(`${PAGE}.hours`, view.hours)],
    [t(`${PAGE}.facts.length`), span(view.semesters, view.years)],
    [t(`${PAGE}.facts.longest`), span(view.longest, view.longestYears)],
    [
      t(`${PAGE}.facts.scheme`),
      view.ownScheme ? scheme : t(`${KEY}.defaultScheme`, { name: scheme }),
    ],
    [
      t(`${PAGE}.facts.students`),
      view.students
        ? t(`${KEY}.studentsSaid`, {
            students: counted(`${PAGE}.students`, view.students),
            regular: number(view.regular),
          })
        : t(`${PAGE}.studentsZero`),
    ],
    [t(`${KEY}.intake`), t(`${KEY}.intakes.${view.isOpen ? 'open' : 'closed'}`)],
    ...(view.altName ? [[t(`${KEY}.altName`), view.altName]] : []),
  ].map(([label, value]) => ({ label, value }))
})
</script>
