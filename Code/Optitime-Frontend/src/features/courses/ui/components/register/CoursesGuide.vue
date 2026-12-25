<template>
  <RegisterGuide
    :base="`${PAGE}.guide`"
    :eyebrow="t('pages.coursesManagement.title')"
    :steps="STEPS"
    :terms="terms"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import RegisterGuide from '@/components/register/RegisterGuide.vue'
import { OFFER_LOOKS, READINESS_LOOKS } from '@/features/courses/lib/courseView'

/**
 * How the courses page works: adding a course, offering it, what keeps it off
 * the timetable, narrowing, and editing or archiving it; then what a row says
 * of its offering and its readiness, each in its colour. A course held back
 * shows its first reason, so one reason stands for them all.
 */
const PAGE = 'pages.coursesManagement.register'
const STEPS = ['add', 'offer', 'ready', 'find', 'edit']
const MARKS = [
  { key: 'draft', label: 'offer.draft', look: OFFER_LOOKS.draft },
  {
    key: 'confirmed',
    label: 'offer.confirmed',
    look: OFFER_LOOKS.confirmed,
    text: 'offer.confirmedText',
  },
  { key: 'none', label: 'offer.none', look: OFFER_LOOKS.none },
  { key: 'ready', label: 'readiness.ready', look: READINESS_LOOKS.ready },
  { key: 'blocked', label: 'reasons.noTeacher', look: READINESS_LOOKS.blocked },
  { key: 'notOffered', label: 'readiness.notOffered', look: READINESS_LOOKS.notOffered },
  { key: 'archived', label: 'readiness.archived', look: READINESS_LOOKS.archived },
]

const { t } = useI18n()

const terms = computed(() =>
  MARKS.map(({ key, label, look, text }) => ({
    label: t(`${PAGE}.${label}`),
    look,
    text: t(`${PAGE}.${text || `guide.terms.${key}`}`),
  })),
)
</script>
