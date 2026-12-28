<template>
  <RegisterWait v-if="!store.initialized" :rows="8" />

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
    :icon="narrowed ? 'bi bi-search' : 'bi bi-person-video3'"
    :text="t(`${KEY}.${narrowed ? 'searchText' : 'noneText'}`)"
    :title="t(`${KEY}.${narrowed ? 'searchTitle' : 'noneTitle'}`)"
  >
    <AppButton v-if="narrowed" icon="bi bi-x-lg" @click="clear()">
      {{ t('common.register.clearAll') }}
    </AppButton>
  </AppEmpty>

  <template v-else>
    <component
      :is="phone ? TeachersCards : TeachersTable"
      :can-create="can.create.value"
      :groups="pageGroups"
      :open-id="shown.open"
      @create="emit('create', $event)"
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
import { useTeachers } from '@/features/instructors/model/composables/useTeacherRegister'
import TeachersCards from '@/features/instructors/ui/components/register/TeachersCards.vue'
import TeachersTable from '@/features/instructors/ui/components/register/TeachersTable.vue'
import { useMedia } from '@/lib/useMedia'
import { usePagedGroups } from '@/lib/usePagedGroups'

/** The teachers under their departments, a page at a time: a table on a desk, short cards on a phone, and what to say with none to show. */
const KEY = 'pages.teachers.empty'

const emit = defineEmits(['create'])
const { t } = useI18n()
const { store, can, views, groups, shown, asked, narrowed, clear, toggle } = useTeachers()
const phone = useMedia('(max-width: 720px)')

/** A page of teachers at a time, their departments' headings with them; the one open is on the page shown. */
const { page, pageSize, total, from, to, pageGroups, turn, setPageSize } = usePagedGroups(
  () => groups.value,
  {
    storageKey: 'teachers',
    asked,
    openId: () => shown.open,
  },
)
</script>
