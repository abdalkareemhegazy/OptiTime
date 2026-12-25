<template>
  <RegisterWait v-if="!store.initialized" :rows="6" />

  <AppEmpty
    v-else-if="store.loadError && !views.length"
    error
    icon="bi bi-wifi-off"
    :text="t(`${KEY}.errorText`)"
    :title="t(`${KEY}.errorTitle`)"
  >
    <AppButton icon="bi bi-arrow-clockwise" :loading="store.loading" @click="store.refresh()">
      {{ t(`${KEY}.retry`) }}
    </AppButton>
  </AppEmpty>

  <AppEmpty
    v-else-if="!groups.length"
    :icon="narrowed ? 'bi bi-search' : 'bi bi-bookmark-star'"
    :text="t(narrowed ? `${KEY}.searchText` : 'pages.specialities.head.noneText')"
    :title="t(narrowed ? `${KEY}.searchTitle` : 'pages.specialities.head.none')"
  >
    <AppButton v-if="narrowed" icon="bi bi-x-lg" @click="clear()">
      {{ t('common.register.clearAll') }}
    </AppButton>
    <AppButton
      v-else-if="can.create.value"
      icon="bi bi-plus-lg"
      variant="primary"
      @click="emit('create')"
    >
      {{ t('pages.specialities.new') }}
    </AppButton>
  </AppEmpty>

  <template v-else>
    <component
      :is="phone ? SpecialitiesCards : SpecialitiesTable"
      :groups="pageGroups"
      :open-id="shown.open"
      @open="toggle"
    />
    <AppPagination
      class="ot-register__pages"
      :from="from"
      :page="page"
      :page-size="pageSize"
      :to="to"
      :total="total"
      @update:page="turn"
      @update:page-size="setPageSize"
    />
  </template>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { useSpecialities } from '@/features/specialities/model/composables/useSpecialityRegister'
import SpecialitiesCards from '@/features/specialities/ui/components/register/SpecialitiesCards.vue'
import SpecialitiesTable from '@/features/specialities/ui/components/register/SpecialitiesTable.vue'
import { useMedia } from '@/lib/useMedia'
import { usePagedGroups } from '@/lib/usePagedGroups'

/** The specialities, a page at a time: a table on a desk, short cards on a phone, and what to say with none to show. */
const KEY = 'pages.specialities.empty'

const emit = defineEmits(['create'])
const { t } = useI18n()
const { store, can, views, groups, shown, asked, narrowed, clear, toggle } = useSpecialities()
const phone = useMedia('(max-width: 720px)')

const { page, pageSize, total, from, to, pageGroups, turn, setPageSize } = usePagedGroups(
  () => groups.value,
  { storageKey: 'specialities', asked, openId: () => shown.open },
)
</script>
