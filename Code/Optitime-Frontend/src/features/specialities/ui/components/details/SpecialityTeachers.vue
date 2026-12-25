<template>
  <div class="ot-about">
    <p v-if="!view.teachers" class="ot-note">
      <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.noTeachers`) }}
    </p>

    <section v-for="part in parts" :key="part.key" class="ot-about">
      <h3 class="ot-paper__title">
        <i :class="part.icon" aria-hidden="true"></i>{{ t(`${KEY}.${part.key}`) }}
      </h3>
      <ol class="ot-bars">
        <li
          v-for="(item, index) in part.items"
          :key="item.key"
          class="ot-bars__item"
          :style="{ '--i': index, '--p': share(item.count), '--tint': item.tint }"
        >
          <b>{{ item.label }}</b>
          <b>{{ counted('pages.specialities.teachers', item.count) }}</b>
          <span class="ot-bars__bar" aria-hidden="true"><span></span></span>
          <span v-if="item.sub" class="ot-bars__sub">{{ item.sub }}</span>
        </li>
      </ol>
    </section>

    <AppButton
      v-if="view.teachers && can.teachers.value"
      class="all"
      icon="bi bi-person-video3"
      tag="router-link"
      :to="{ name: 'instructors-management', query: { specialization: view.id } }"
    >
      {{ t(`${KEY}.allTeachers`) }}
    </AppButton>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import { NONE } from '@/features/specialities/lib/specialityView'
import { useSpecialities } from '@/features/specialities/model/composables/useSpecialityRegister'
import { useSpecialityWords } from '@/features/specialities/model/composables/useSpecialityWords'

/**
 * Who holds a speciality: the departments they teach in, under their
 * colleges' colours, and their ranks, each with its share of them; and the
 * way to the teachers themselves for whoever may open their page.
 */
const KEY = 'pages.specialities.details'

const props = defineProps({ view: { type: Object, required: true } })

const { t, counted } = useSpecialityWords()
const { can } = useSpecialities()

const share = (count) => `${(count / Math.max(1, props.view.teachers)) * 100}%`

const parts = computed(() =>
  props.view.teachers
    ? [
        {
          key: 'departments',
          icon: 'bi bi-diagram-3',
          items: props.view.where.map((one) => ({
            key: one.id || NONE,
            label: one.departmentName || t('pages.specialities.noDepartment'),
            sub: one.facultyName ?? '',
            tint: one.facultyColor || undefined,
            count: one.count,
          })),
        },
        {
          key: 'ranks',
          icon: 'bi bi-mortarboard',
          items: props.view.ranks.map((one) => ({
            key: one.key,
            label:
              one.key === NONE
                ? t('pages.specialities.noRank')
                : t(`pages.teachingProfile.ranks.${one.key}`),
            count: one.count,
          })),
        },
      ]
    : [],
)
</script>

<style scoped>
.all {
  justify-self: start;
}
</style>
