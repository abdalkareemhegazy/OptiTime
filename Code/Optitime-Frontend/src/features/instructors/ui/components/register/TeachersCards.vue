<template>
  <section v-for="group in groups" :key="group.key">
    <h3 class="ot-cards__head" :style="{ '--tint': group.tint }">
      <span class="ot-reg__dot" aria-hidden="true"></span>
      <span class="ot-reg__heading">{{ group.title }}</span>
      <span class="ot-reg__tally">{{ counted(`${KEY}.shown`, group.size) }}</span>
    </h3>
    <ul class="ot-cards__list">
      <li v-for="(view, index) in group.rows" :key="view.id" :style="{ '--i': index }">
        <button
          type="button"
          class="ot-card"
          :class="{ 'is-open': openId === view.id }"
          :data-row="view.id"
          @click="emit('open', view.id)"
        >
          <span class="ot-card__top">
            <span class="ot-card__name">{{ view.name }}</span>
          </span>
          <span class="ot-card__facts">
            <span v-if="view.specialization">{{ view.specialization }}</span>
            <span>{{ load(view) }}</span>
            <span>{{ courses(view) }}</span>
          </span>
          <span class="ot-card__badges">
            <TeacherBadge :state="view.state" />
            <span v-if="view.missing.length" class="ot-badge" :class="RECORD_LOOK">
              {{ t(`${KEY}.record.incomplete`) }}
            </span>
            <span v-for="lack in view.lacks" :key="lack" class="ot-badge is-danger is-plain">
              {{ t(`${KEY}.lacksOne.${lack}`) }}
            </span>
          </span>
        </button>
      </li>
      <li v-if="canCreate && group.key !== 'none'" class="ot-cards__more">
        <AppButton
          :aria-label="t(`${KEY}.newIn`, { name: group.title })"
          icon="bi bi-person-plus"
          size="small"
          @click="emit('create', group.key)"
        >
          {{ t(`${KEY}.new`) }}
        </AppButton>
      </li>
    </ul>
  </section>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import { RECORD_LOOK } from '@/features/instructors/lib/teacherView'
import { useTeacherWords } from '@/features/instructors/model/composables/useTeacherWords'
import TeacherBadge from '@/features/instructors/ui/components/register/TeacherBadge.vue'

/** The teachers on a phone: a short card each under their department, the table's values in a sentence. */
const KEY = 'pages.teachers'

defineProps({
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
  canCreate: { type: Boolean, default: false },
})
const emit = defineEmits(['open', 'create'])

const { t, counted, load, courses } = useTeacherWords()
</script>
