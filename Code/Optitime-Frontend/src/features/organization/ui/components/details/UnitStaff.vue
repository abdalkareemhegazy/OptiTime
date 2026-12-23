<template>
  <div class="ot-about">
    <p v-if="staff.failed.value" class="ot-note is-danger" role="alert">
      <i class="bi bi-wifi-off" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.failed`) }}</span>
      <AppButton class="ot-note__press" size="small" variant="quiet" @click="staff.load()">
        {{ t(`${PAGE}.empty.retry`) }}
      </AppButton>
    </p>

    <!-- Who works here -->
    <span v-if="staff.loading.value && !staff.members.value.length" class="ot-skeleton"></span>
    <div v-else-if="staff.members.value.length" class="ot-list">
      <PersonLine v-for="person in staff.members.value" :key="person.id" :person="person">
        <span v-if="person.id === view.leader?.id" class="ot-badge is-plain">
          {{ t(`${PAGE}.leader.post.unit`) }}
        </span>
        <AppButton
          v-if="can.staff.value"
          icon="bi bi-person-dash"
          :loading="staff.busy.value === person.id"
          size="small"
          variant="quiet"
          @click="staff.takeOut(person)"
        >
          {{ t(`${KEY}.takeOut`) }}
        </AppButton>
      </PersonLine>
    </div>
    <AppEmpty
      v-else-if="!staff.failed.value"
      icon="bi bi-people"
      :text="t(`${KEY}.noneText`)"
      :title="t(`${KEY}.none`)"
    />

    <!-- Placing someone here -->
    <section v-if="can.staff.value && view.isOpen" class="ot-form__group">
      <AppTextField
        :hint="t(`${KEY}.findHint`)"
        icon="bi bi-search"
        :label="t(`${KEY}.find`)"
        :model-value="found.words"
        type="search"
        @update:model-value="staff.finder.find"
      />
      <div v-if="staff.choices.value.length" class="ot-list">
        <PersonLine
          v-for="person in staff.choices.value"
          :key="person.id"
          :disabled="Boolean(staff.busy.value)"
          :meta="whereNow(person)"
          :person="person"
          press
          @click="staff.place(person)"
        >
          <span class="ot-link">{{ t(`${KEY}.place`) }}</span>
        </PersonLine>
      </div>
      <p v-else-if="found.asked && !found.searching" class="ot-about__hint">
        {{ t(`${KEY}.noneFound`) }}
      </p>
    </section>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import { useUnitStaff } from '@/features/organization/model/composables/useUnitStaff'
import PersonLine from '@/features/organization/ui/components/details/PersonLine.vue'
import { localName } from '@/lib/names'

/**
 * Who works in an office, and placing someone there or taking them out, at
 * once: each person found says the office they are in now, so a move is seen
 * before it is made.
 */
const PAGE = 'pages.organization'
const KEY = `${PAGE}.details.staff`

const props = defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const { can } = useStructure()
const staff = useUnitStaff(() => props.view)
const { found } = staff.finder

const whereNow = (person) =>
  [
    localName(person.role),
    person.unit ? t(`${KEY}.inUnit`, { unit: localName(person.unit) }) : t(`${KEY}.inNone`),
  ]
    .filter(Boolean)
    .join(' · ')
</script>
