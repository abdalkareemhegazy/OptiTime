<template>
  <RegisterWait v-if="!store.initialized" />

  <AppEmpty
    v-else-if="store.loadError && !views.length"
    error
    icon="bi bi-wifi-off"
    :text="t(`${EMPTY}.errorText`)"
    :title="t(`${EMPTY}.errorTitle`)"
  >
    <AppButton icon="bi bi-arrow-clockwise" :loading="store.loading" @click="store.refresh()">
      {{ t(`${EMPTY}.retry`) }}
    </AppButton>
  </AppEmpty>

  <AppEmpty
    v-else-if="!visible.length"
    :icon="narrowed ? 'bi bi-search' : 'bi bi-journals'"
    :text="t(`${EMPTY}.${narrowed ? 'searchText' : 'noneText'}`)"
    :title="t(`${EMPTY}.${narrowed ? 'searchTitle' : 'noneTitle'}`)"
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
      {{ t('pages.coursesManagement.actions.newCourse') }}
    </AppButton>
  </AppEmpty>

  <template v-else>
    <component
      :is="phone ? CoursesCards : CoursesTable"
      :groups="pageGroups"
      :open-id="shown.open"
      :page="page"
      @open="shown.open = $event"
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
import { useRegister } from '@/features/courses/model/composables/useCourseRegister'
import CoursesCards from '@/features/courses/ui/components/register/CoursesCards.vue'
import CoursesTable from '@/features/courses/ui/components/register/CoursesTable.vue'
import { useMedia } from '@/lib/useMedia'
import { usePagedGroups } from '@/lib/usePagedGroups'

/**
 * The register's courses, a page at a time under their departments: a table
 * on a desk, short cards on a phone, and what to say when there is nothing to
 * show. A course pressed opens its details.
 */
const EMPTY = 'pages.coursesManagement.empty'

const emit = defineEmits(['create'])
const { t } = useI18n()
const { store, can, views, visible, groups, shown, asked, narrowed, clear } = useRegister()
const phone = useMedia('(max-width: 720px)')

/* ---- A page of courses, its departments' headings with it --------------------------------- */

const { page, pageSize, total, from, to, pageGroups, turn, setPageSize } = usePagedGroups(
  () => groups.value,
  {
    storageKey: 'courses',
    asked,
    // A course asked for by the address, or by a requirement, is on the page shown.
    openId: () => shown.open,
    headingOf: (group) => ({
      key: group.key,
      title: group.first.departmentName || '—',
      // The college is said while all of them are listed.
      sub: shown.college ? '' : group.first.facultyName,
      tint: group.first.facultyColor || 'var(--ot-border-strong)',
      offered: group.offered,
    }),
  },
)
</script>
