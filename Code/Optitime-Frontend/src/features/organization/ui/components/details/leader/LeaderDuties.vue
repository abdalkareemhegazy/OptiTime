<template>
  <section class="ot-form__group">
    <header class="ot-form__head">
      <h3 class="ot-form__title">{{ t(`${KEY}.title.${view.kind}`) }}</h3>
      <p class="ot-form__hint">{{ hint }}</p>
    </header>

    <template v-if="role">
      <p v-if="!role.role?.is_active" class="ot-note is-danger">
        <i class="bi bi-slash-circle" aria-hidden="true"></i>{{ t(`${KEY}.roleClosed`) }}
      </p>
      <ul v-if="role.permissions.length" class="ot-entries">
        <li v-for="(duty, index) in role.permissions" :key="duty.code" :style="{ '--i': index }">
          <span class="ot-entry">
            <span class="ot-entry__words">
              <b
                ><i
                  :class="GROUP_ICONS[duty.group] ?? 'bi bi-check2-circle'"
                  aria-hidden="true"
                ></i>
                {{ localName(duty) }}</b
              >
            </span>
          </span>
        </li>
      </ul>
      <p v-else class="ot-about__hint">{{ t(`${KEY}.none`) }}</p>
      <AppButton
        v-if="can.roles.value"
        class="ot-facts__press"
        icon="bi bi-shield-lock"
        size="small"
        tag="router-link"
        to="/admin/roles"
        variant="ghost"
      >
        {{ t(`${KEY}.toRoles`) }}
      </AppButton>
    </template>
  </section>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/**
 * What the post lets its holder do: a dean's and a head's, read from their
 * role as it stands and changed on the roles page; a manager is given no
 * role, and does what their own roles allow.
 */
const PAGE = 'pages.organization'
const KEY = `${PAGE}.details.duties`
const ROLES = { faculty: 'dean', department: 'department_head' }
/** An icon for each part of the system a permission belongs to. */
const GROUP_ICONS = {
  core: 'bi bi-house',
  administration: 'bi bi-shield-lock',
  system: 'bi bi-cpu',
  intelligence: 'bi bi-stars',
  organisation: 'bi bi-diagram-3',
  catalogue: 'bi bi-journal-bookmark',
  scheduling: 'bi bi-calendar3-week',
  staff: 'bi bi-person-badge',
  teaching: 'bi bi-person-video3',
  learning: 'bi bi-mortarboard',
  examinations: 'bi bi-clipboard-check',
  reporting: 'bi bi-graph-up',
}

const props = defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const counted = useCounted()
const { can, duties } = useStructure()

const role = computed(() => duties.value[ROLES[props.view.kind]] ?? null)
const hint = computed(() => {
  if (!role.value) return t(`${KEY}.manager`)
  const reach = t(`${KEY}.reach.${props.view.kind}`, { unit: props.view.name })
  return `${reach} ${counted(`${KEY}.holders`, role.value.holders, { zero: true })}`
})
</script>
