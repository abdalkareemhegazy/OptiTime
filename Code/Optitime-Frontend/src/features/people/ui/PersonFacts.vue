<template>
  <RegisterWait v-if="!details" :rows="5" />
  <div v-else class="person">
    <p v-if="details.missing.length" class="ot-note is-warning">
      <i class="bi bi-info-circle" aria-hidden="true"></i>
      {{
        t(`${KEY}.missing`, {
          fields: details.missing
            .map((field) => t(`${KEY}.fields.${field}`))
            .join(t(`${KEY}.comma`)),
        })
      }}
    </p>
    <section v-for="group in groups" :key="group.key" class="person__group">
      <h4 class="person__title">{{ t(`${KEY}.groups.${group.key}`) }}</h4>
      <dl class="ot-facts">
        <div v-for="fact in group.facts" :key="fact.field" class="ot-facts__item">
          <dt>{{ t(`${KEY}.fields.${fact.field}`) }}</dt>
          <dd :dir="fact.ltr ? 'ltr' : undefined">{{ fact.value }}</dd>
        </div>
      </dl>
    </section>
    <p v-if="!groups.length" class="ot-paper__sub">{{ t(`${KEY}.nothing`) }}</p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { countryName } from '@/lib/countries'
import { longDate } from '@/lib/formats'

/** A person's own record as it stands, under its headings: only what is known is listed, and what is missing is said once. */
const KEY = 'pages.people'
const GROUPS = {
  contact: ['phone', 'second_phone', 'personal_email'],
  home: ['address_country', 'address_city', 'address_line'],
  emergency: ['emergency_name', 'emergency_relation', 'emergency_phone'],
  identity: [
    'father_name',
    'mother_name',
    'gender',
    'date_of_birth',
    'place_of_birth',
    'nationality',
    'joined_on',
    'id_document',
  ],
}
const LTR = ['phone', 'second_phone', 'personal_email', 'emergency_phone']

const props = defineProps({ details: { type: Object, default: null } })

const { t, locale } = useI18n()

function said(field, value) {
  if (field === 'gender') return t(`${KEY}.genders.${value}`)
  if (field === 'emergency_relation') return t(`${KEY}.relations.${value}`)
  if (['nationality', 'address_country'].includes(field)) return countryName(value, locale.value)
  if (['date_of_birth', 'joined_on'].includes(field)) return longDate(value)
  if (field === 'id_document') {
    const kind = t(`${KEY}.documents.${value.type}`)
    return value.readable ? t(`${KEY}.document.endsWith`, { type: kind, last4: value.last4 }) : kind
  }
  return value
}

const groups = computed(() =>
  Object.entries(GROUPS)
    .map(([key, fields]) => ({
      key,
      facts: fields
        .filter((field) => props.details[field])
        .map((field) => ({
          field,
          value: said(field, props.details[field]),
          ltr: LTR.includes(field),
        })),
    }))
    .filter((group) => group.facts.length),
)
</script>

<style scoped>
.person,
.person__group {
  display: grid;
  gap: var(--ot-s-3);
}

.person {
  gap: var(--ot-s-5);
}

.person__title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}
</style>
