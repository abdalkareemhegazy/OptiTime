<template>
  <AppShell :page-title="t('routes.dashboard')">
    <template #default="{ user }">
      <div class="dash">
        <DashboardHero
          :badge="heroBadge"
          :subtitle="heroSubtitle"
          :term="term"
          :user-name="user?.name"
        />

        <template v-if="isAdminView">
          <!-- Headline counts -->
          <div class="dash__tiles">
            <DashboardStatTile
              v-for="(tile, index) in tiles"
              :key="tile.key"
              :icon="tile.icon"
              :index="index"
              :label="tile.label"
              :hint="tile.hint"
              :tint="tile.tint"
              :to="tile.to"
              :value="tile.value"
            />
          </div>

          <!-- Composition -->
          <div class="dash__grid dash__grid--three">
            <DashboardCard
              :index="0"
              icon="bi bi-people-fill"
              :subtitle="t('pages.dashboard.population.subtitle')"
              :title="t('pages.dashboard.population.title')"
            >
              <div class="population">
                <DashboardDonut
                  :aria-label="t('pages.dashboard.population.title')"
                  :center-label="t('pages.dashboard.population.total')"
                  :segments="roleSegments"
                />
                <ul class="legend">
                  <li v-for="(seg, i) in roleSegments" :key="seg.key" :style="{ '--i': i }">
                    <span class="legend__swatch" :style="{ background: seg.color }"></span>
                    <span class="legend__label">{{ seg.label }}</span>
                    <span class="legend__value">{{ seg.value }}</span>
                  </li>
                </ul>
              </div>
            </DashboardCard>

            <DashboardCard
              :index="1"
              icon="bi bi-door-open-fill"
              :subtitle="t('pages.dashboard.capacity.subtitle')"
              :title="t('pages.dashboard.capacity.title')"
            >
              <template #action>
                <span class="seat-total">
                  <AppCountUp :value="totals?.seats || 0" :delay="300" />
                  <small>{{ t('pages.dashboard.capacity.seats') }}</small>
                </span>
              </template>
              <DashboardBarList :rows="capacityRows" />
            </DashboardCard>

            <DashboardCard
              :index="2"
              icon="bi bi-mortarboard-fill"
              :subtitle="t('pages.dashboard.yearLevels.subtitle')"
              :title="t('pages.dashboard.yearLevels.title')"
            >
              <DashboardBarList :rows="yearRows" />
            </DashboardCard>
          </div>

          <!-- Operations -->
          <div class="dash__grid dash__grid--split">
            <DashboardCard
              :index="3"
              icon="bi bi-clipboard2-check-fill"
              :subtitle="t('pages.dashboard.readiness.subtitle')"
              :title="t('pages.dashboard.readiness.title')"
            >
              <DashboardReadiness :checks="readiness" :score="readinessScore" />
            </DashboardCard>

            <DashboardCard
              :index="4"
              icon="bi bi-activity"
              :subtitle="t('pages.dashboard.activity.subtitle')"
              :title="t('pages.dashboard.activity.title')"
            >
              <template #action>
                <RouterLink class="card-link" :to="{ name: 'audit-logs' }">
                  {{ t('pages.dashboard.activity.viewAll') }}
                  <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                </RouterLink>
              </template>
              <DashboardActivity :items="activity" />
            </DashboardCard>
          </div>
        </template>

        <!-- The coordinator's own screen, built from what this role may read -->
        <template v-else-if="isCoordinatorView">
          <div v-if="coordLoading" class="dash__tiles dash__tiles--four" aria-busy="true">
            <div v-for="n in 4" :key="n" class="skel-tile" :style="{ '--i': n }"></div>
          </div>

          <section v-else-if="coordError" class="cfail">
            <span class="cfail__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
            <h2 class="cfail__title">{{ t(`${KEY}.errorTitle`) }}</h2>
            <p class="cfail__text">{{ t(`${KEY}.errorText`) }}</p>
            <button type="button" class="cfail__retry" @click="reloadCoordinator">
              <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
              {{ t(`${KEY}.retry`) }}
            </button>
          </section>

          <section v-else-if="coordEmpty" class="cempty">
            <span class="cempty__icon"><i class="bi bi-inboxes" aria-hidden="true"></i></span>
            <h2 class="cempty__title">{{ t(`${KEY}.emptyTitle`) }}</h2>
            <p class="cempty__text">{{ t(`${KEY}.emptyText`) }}</p>
          </section>

          <template v-else>
            <!-- Said plainly, rather than showing zeros as though nothing existed -->
            <p v-if="failedSources.length" class="cnote">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
              {{ t(`${KEY}.loadFailed`) }}
            </p>

            <div class="dash__tiles dash__tiles--four">
              <DashboardStatTile
                v-for="(tile, index) in coordinatorTiles"
                :key="tile.key"
                :hint="tile.hint"
                :icon="tile.icon"
                :index="index"
                :label="tile.label"
                :tint="tile.tint"
                :to="tile.to"
                :value="tile.value"
              />
            </div>

            <div class="dash__grid dash__grid--split">
              <DashboardCard
                :index="0"
                icon="bi bi-calendar3-week"
                :subtitle="t(`${KEY}.cards.week.subtitle`)"
                :title="t(`${KEY}.cards.week.title`)"
              >
                <CoordinatorWeekPanel
                  :capacity="capacity"
                  :rooms-in-service="rooms.inService"
                  :shape="week"
                />
              </DashboardCard>

              <DashboardCard
                :index="1"
                icon="bi bi-inbox-fill"
                :subtitle="t(`${KEY}.cards.requests.subtitle`)"
                :title="t(`${KEY}.cards.requests.title`)"
              >
                <template #action>
                  <RouterLink class="card-link" :to="{ name: 'coordinator-lecture-requests' }">
                    {{ t(`${KEY}.cards.requests.viewAll`) }}
                    <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                  </RouterLink>
                </template>
                <CoordinatorRequestQueue
                  :apologies="requests.apologies"
                  :items="requests.waiting"
                  :makeups="requests.makeups"
                  :pending="requests.pending"
                />
              </DashboardCard>
            </div>

            <div class="dash__grid dash__grid--split">
              <DashboardCard
                :index="2"
                icon="bi bi-calendar-check-fill"
                :subtitle="t(`${KEY}.cards.plan.subtitle`)"
                :title="t(`${KEY}.cards.plan.title`)"
              >
                <template #action>
                  <RouterLink class="card-link" :to="{ name: 'coordinator-weekly-schedule' }">
                    {{ t(`${KEY}.cards.plan.open`) }}
                    <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                  </RouterLink>
                </template>
                <CoordinatorPlanPanel :plan="plans.current" :plans="plans" />
              </DashboardCard>

              <DashboardCard
                :index="3"
                icon="bi bi-clipboard2-check-fill"
                :subtitle="t(`${KEY}.cards.readiness.subtitle`)"
                :title="t(`${KEY}.cards.readiness.title`)"
              >
                <DashboardReadiness :checks="coordReadiness" :score="coordScore" />
              </DashboardCard>
            </div>
          </template>
        </template>

        <!-- The teacher's own screen: today, this week, and what is waiting -->
        <template v-else-if="isInstructorView">
          <div v-if="teachLoading" class="dash__tiles dash__tiles--four" aria-busy="true">
            <div v-for="n in 4" :key="n" class="skel-tile" :style="{ '--i': n }"></div>
          </div>

          <section v-else-if="teachError" class="cfail">
            <span class="cfail__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
            <h2 class="cfail__title">{{ t(`${IKEY}.errorTitle`) }}</h2>
            <p class="cfail__text">{{ t(`${IKEY}.errorText`) }}</p>
            <button type="button" class="cfail__retry" @click="reloadTeacher">
              <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
              {{ t(`${IKEY}.retry`) }}
            </button>
          </section>

          <section v-else-if="teachEmpty" class="cempty">
            <span class="cempty__icon"
              ><i class="bi bi-calendar2-week" aria-hidden="true"></i
            ></span>
            <h2 class="cempty__title">{{ t(`${IKEY}.emptyTitle`) }}</h2>
            <p class="cempty__text">{{ t(`${IKEY}.emptyText`) }}</p>
            <RouterLink class="cempty__link" :to="{ name: 'instructor-self-availability' }">
              {{ t(`${IKEY}.prompts.availability`) }}
              <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
            </RouterLink>
          </section>

          <template v-else>
            <p v-if="teachFailed.length" class="cnote">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
              {{ t(`${IKEY}.loadFailed`) }}
            </p>

            <div class="dash__tiles dash__tiles--four">
              <DashboardStatTile
                v-for="(tile, index) in instructorTiles"
                :key="tile.key"
                :hint="tile.hint"
                :icon="tile.icon"
                :index="index"
                :label="tile.label"
                :tint="tile.tint"
                :to="tile.to"
                :value="tile.value"
              />
            </div>

            <!-- What needs doing, each one a link to where it is done -->
            <ul v-if="teachPrompts.length" class="prompts">
              <li v-for="prompt in teachPrompts" :key="prompt" class="prompt">
                <i class="bi bi-lightbulb" aria-hidden="true"></i>
                <span>{{ t(`${IKEY}.prompts.${prompt}`) }}</span>
                <RouterLink
                  v-if="prompt === 'availability'"
                  class="prompt__go"
                  :to="{ name: 'instructor-self-availability' }"
                >
                  {{ t(`${IKEY}.prompts.go`) }}
                </RouterLink>
              </li>
            </ul>

            <div class="dash__grid dash__grid--split">
              <DashboardCard
                :index="0"
                icon="bi bi-calendar-day"
                :subtitle="t(`${IKEY}.cards.today.subtitle`)"
                :title="t(`${IKEY}.cards.today.title`)"
              >
                <template #action>
                  <RouterLink class="card-link" :to="{ name: 'instructor-weekly-schedule' }">
                    {{ t(`${IKEY}.cards.today.open`) }}
                    <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                  </RouterLink>
                </template>
                <InstructorTodayPanel
                  :next-day-label="nextDayLabel"
                  :published="teachPublished"
                  :week="teachWeek"
                />
              </DashboardCard>

              <DashboardCard
                :index="1"
                icon="bi bi-speedometer2"
                :subtitle="t(`${IKEY}.cards.load.subtitle`)"
                :title="t(`${IKEY}.cards.load.title`)"
              >
                <InstructorLoadPanel
                  :day-labels="dayLabels"
                  :per-day="teachWeek.perDay"
                  :workload="teachLoad"
                />
              </DashboardCard>
            </div>

            <DashboardCard
              :index="2"
              icon="bi bi-calendar2-check"
              :subtitle="t(`${IKEY}.cards.availability.subtitle`)"
              :title="t(`${IKEY}.cards.availability.title`)"
            >
              <template #action>
                <RouterLink class="card-link" :to="{ name: 'instructor-self-availability' }">
                  {{ t(`${IKEY}.cards.availability.open`) }}
                  <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                </RouterLink>
              </template>
              <InstructorAvailabilityPanel :availability="teachAvailability" />
            </DashboardCard>
          </template>
        </template>

        <!-- The student's own screen: today, this week, and how it is going -->
        <template v-else-if="isStudentView">
          <div v-if="studLoading" class="dash__tiles dash__tiles--four" aria-busy="true">
            <div v-for="n in 4" :key="n" class="skel-tile" :style="{ '--i': n }"></div>
          </div>

          <section v-else-if="studError" class="cfail">
            <span class="cfail__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
            <h2 class="cfail__title">{{ t(`${SKEY}.errorTitle`) }}</h2>
            <p class="cfail__text">{{ t(`${SKEY}.errorText`) }}</p>
            <button type="button" class="cfail__retry" @click="reloadStudent">
              <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
              {{ t(`${SKEY}.retry`) }}
            </button>
          </section>

          <section v-else-if="studEmpty" class="cempty">
            <span class="cempty__icon"
              ><i class="bi bi-calendar2-week" aria-hidden="true"></i
            ></span>
            <h2 class="cempty__title">{{ t(`${SKEY}.emptyTitle`) }}</h2>
            <p class="cempty__text">{{ t(`${SKEY}.emptyText`) }}</p>
          </section>

          <template v-else>
            <p v-if="studFailed.length" class="cnote">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
              {{ t(`${SKEY}.loadFailed`) }}
            </p>

            <div class="dash__tiles dash__tiles--four">
              <DashboardStatTile
                v-for="(tile, index) in studentTiles"
                :key="tile.key"
                :hint="tile.hint"
                :icon="tile.icon"
                :index="index"
                :label="tile.label"
                :tint="tile.tint"
                :to="tile.to"
                :value="tile.value"
              />
            </div>

            <!-- Facts worth knowing, rather than chores -->
            <ul v-if="studPrompts.length" class="prompts">
              <li v-for="prompt in studPrompts" :key="prompt" class="prompt">
                <i class="bi bi-lightbulb" aria-hidden="true"></i>
                <span>{{ t(`${SKEY}.prompts.${prompt}`) }}</span>
              </li>
            </ul>

            <div class="dash__grid dash__grid--split">
              <DashboardCard
                :index="0"
                icon="bi bi-calendar-day"
                :subtitle="t(`${SKEY}.cards.today.subtitle`)"
                :title="t(`${SKEY}.cards.today.title`)"
              >
                <template #action>
                  <RouterLink class="card-link" :to="{ name: 'student-weekly-schedule' }">
                    {{ t(`${SKEY}.cards.today.open`) }}
                    <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                  </RouterLink>
                </template>
                <StudentTodayPanel
                  :next-day-label="studNextDayLabel"
                  :published="studPublished"
                  :week="studWeek"
                />
              </DashboardCard>

              <DashboardCard
                :index="1"
                icon="bi bi-mortarboard"
                :subtitle="t(`${SKEY}.cards.marks.subtitle`)"
                :title="t(`${SKEY}.cards.marks.title`)"
              >
                <template #action>
                  <RouterLink class="card-link" :to="{ name: 'student-grades' }">
                    {{ t(`${SKEY}.cards.marks.open`) }}
                    <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                  </RouterLink>
                </template>
                <StudentMarksPanel :marks="studMarks" />
              </DashboardCard>
            </div>
          </template>
        </template>

        <!-- The exams office: what is marked, and what is worth picking up -->
        <template v-else-if="isExamsView">
          <div v-if="examLoading" class="dash__tiles dash__tiles--four" aria-busy="true">
            <div v-for="n in 4" :key="n" class="skel-tile" :style="{ '--i': n }"></div>
          </div>

          <section v-else-if="examError" class="cfail">
            <span class="cfail__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
            <h2 class="cfail__title">{{ t(`${XKEY}.errorTitle`) }}</h2>
            <p class="cfail__text">{{ t(`${XKEY}.errorText`) }}</p>
            <button type="button" class="cfail__retry" @click="reloadExams">
              <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
              {{ t(`${XKEY}.retry`) }}
            </button>
          </section>

          <section v-else-if="examEmpty" class="cempty">
            <span class="cempty__icon"><i class="bi bi-clipboard-x" aria-hidden="true"></i></span>
            <h2 class="cempty__title">{{ t(`${XKEY}.emptyTitle`) }}</h2>
            <p class="cempty__text">{{ t(`${XKEY}.emptyText`) }}</p>
            <RouterLink class="cempty__link" :to="{ name: 'exams-dashboard' }">
              {{ t(`${XKEY}.cards.queue.open`) }}
              <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
            </RouterLink>
          </section>

          <template v-else>
            <div class="dash__tiles dash__tiles--four">
              <DashboardStatTile
                v-for="(tile, index) in examsTiles"
                :key="tile.key"
                :hint="tile.hint"
                :icon="tile.icon"
                :index="index"
                :label="tile.label"
                :tint="tile.tint"
                :to="tile.to"
                :value="tile.value"
              />
            </div>

            <!-- Facts worth knowing, rather than chores -->
            <ul v-if="examPrompts.length" class="prompts">
              <li v-for="prompt in examPrompts" :key="prompt" class="prompt">
                <i class="bi bi-lightbulb" aria-hidden="true"></i>
                <span>{{ t(`${XKEY}.prompts.${prompt}`) }}</span>
                <RouterLink class="prompt__go" :to="{ name: 'exams-dashboard' }">
                  {{ t(`${XKEY}.cards.queue.open`) }}
                </RouterLink>
              </li>
            </ul>

            <DashboardCard
              :index="0"
              icon="bi bi-clipboard-check"
              :subtitle="t(`${XKEY}.cards.queue.subtitle`)"
              :title="t(`${XKEY}.cards.queue.title`)"
            >
              <template #action>
                <RouterLink class="card-link" :to="{ name: 'exams-dashboard' }">
                  {{ t(`${XKEY}.cards.queue.open`) }}
                  <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                </RouterLink>
              </template>
              <ExamsQueuePanel
                :published="examPublished"
                :queue="examQueue"
                :ready-to-close="examReady"
              />
            </DashboardCard>
          </template>
        </template>

        <!-- Senior management: how hard the week works the institution -->
        <template v-else-if="isManagementView">
          <div v-if="mgmtLoading" class="dash__tiles dash__tiles--four" aria-busy="true">
            <div v-for="n in 4" :key="n" class="skel-tile" :style="{ '--i': n }"></div>
          </div>

          <section v-else-if="mgmtError" class="cfail">
            <span class="cfail__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
            <h2 class="cfail__title">{{ t(`${MKEY}.errorTitle`) }}</h2>
            <p class="cfail__text">{{ t(`${MKEY}.errorText`) }}</p>
            <button type="button" class="cfail__retry" @click="reloadManagement">
              <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
              {{ t(`${MKEY}.retry`) }}
            </button>
          </section>

          <!-- No term, no published plan, or a plan with nothing in it: three
               different facts, and a zero would have read the same for all. -->
          <section v-else-if="mgmtNote" class="cempty">
            <span class="cempty__icon"><i class="bi bi-graph-up" aria-hidden="true"></i></span>
            <h2 class="cempty__title">{{ t(`${MKEY}.notes.${mgmtNote}.title`) }}</h2>
            <p class="cempty__text">{{ t(`${MKEY}.notes.${mgmtNote}.text`) }}</p>
            <RouterLink class="cempty__link" :to="{ name: 'management-reports' }">
              {{ t(`${MKEY}.openReports`) }}
              <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
            </RouterLink>
          </section>

          <template v-else>
            <div class="dash__tiles dash__tiles--four">
              <DashboardStatTile
                v-for="(tile, index) in managementTiles"
                :key="tile.key"
                :hint="tile.hint"
                :icon="tile.icon"
                :index="index"
                :label="tile.label"
                :tint="tile.tint"
                :to="tile.to"
                :value="tile.value"
              />
            </div>

            <div class="dash__grid dash__grid--split">
              <DashboardCard
                :index="0"
                icon="bi bi-speedometer"
                :subtitle="t(`${MKEY}.cards.pulse.subtitle`)"
                :title="t(`${MKEY}.cards.pulse.title`)"
              >
                <template #action>
                  <RouterLink
                    class="card-link"
                    :to="{ name: 'management-reports', query: { focus: 'rooms' } }"
                  >
                    {{ t(`${MKEY}.cards.pulse.open`) }}
                    <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                  </RouterLink>
                </template>
                <ManagementPulsePanel :view="mgmtView" />
              </DashboardCard>

              <DashboardCard
                :index="1"
                icon="bi bi-bar-chart-steps"
                :subtitle="t(`${MKEY}.cards.week.subtitle`)"
                :title="t(`${MKEY}.cards.week.title`)"
              >
                <template #action>
                  <RouterLink
                    class="card-link"
                    :to="{ name: 'management-reports', query: { focus: 'week' } }"
                  >
                    {{ t(`${MKEY}.cards.week.open`) }}
                    <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                  </RouterLink>
                </template>
                <ManagementWeekPanel
                  :peak="mgmtPeak"
                  :peak-window="mgmtView.peak"
                  :week="mgmtWeek"
                />
              </DashboardCard>
            </div>

            <div class="dash__grid dash__grid--split">
              <DashboardCard
                :index="2"
                icon="bi bi-shield-check"
                :subtitle="t(`${MKEY}.cards.health.subtitle`)"
                :title="t(`${MKEY}.cards.health.title`)"
              >
                <template #action>
                  <RouterLink
                    class="card-link"
                    :to="{ name: 'management-reports', query: { focus: 'compliance' } }"
                  >
                    {{ t(`${MKEY}.cards.health.open`) }}
                    <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
                  </RouterLink>
                </template>
                <ManagementHealthPanel :findings="mgmtFindings" :limit="6" />
              </DashboardCard>

              <DashboardCard
                :index="3"
                icon="bi bi-person-workspace"
                :subtitle="t(`${MKEY}.cards.load.subtitle`)"
                :title="t(`${MKEY}.cards.load.title`)"
              >
                <ManagementLoadPanel :instructors="mgmtView.instructors" />
              </DashboardCard>
            </div>
          </template>
        </template>

        <!-- A role without a home screen of its own sees its account at a glance -->
        <DashboardCard
          v-if="isGeneralView"
          :index="4"
          icon="bi bi-person-badge"
          :subtitle="t('pages.dashboard.general.subtitle')"
          :title="t('pages.dashboard.general.title')"
        >
          <AccountGlance />
        </DashboardCard>

        <!-- Shortcuts, for every role -->
        <DashboardCard
          v-if="quickItems.length"
          :index="5"
          icon="bi bi-grid-3x3-gap-fill"
          :subtitle="t('pages.dashboard.quick.subtitle')"
          :title="t('pages.dashboard.quick.title')"
        >
          <div class="quick">
            <RouterLink
              v-for="(item, index) in quickItems"
              :key="item.id"
              class="quick__item"
              :style="{ '--i': index }"
              :to="{ name: item.routeName }"
            >
              <span class="quick__icon"><i :class="item.icon" aria-hidden="true"></i></span>
              <span class="quick__label">{{ t(item.labelKey) }}</span>
              <i class="bi bi-arrow-right-short quick__go" aria-hidden="true"></i>
            </RouterLink>
          </div>
        </DashboardCard>
      </div>
    </template>
  </AppShell>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { useAdminDashboard } from '@/features/dashboard/model/composables/useAdminDashboard'
import { useCoordinatorDashboard } from '@/features/dashboard/model/composables/useCoordinatorDashboard'
import { useInstructorDashboard } from '@/features/dashboard/model/composables/useInstructorDashboard'
import { useStudentDashboard } from '@/features/dashboard/model/composables/useStudentDashboard'
import { useExamsOfficeDashboard } from '@/features/dashboard/model/composables/useExamsOfficeDashboard'
import { useManagementDashboard } from '@/features/dashboard/model/composables/useManagementDashboard'
import CoordinatorPlanPanel from '@/features/dashboard/ui/components/CoordinatorPlanPanel.vue'
import CoordinatorRequestQueue from '@/features/dashboard/ui/components/CoordinatorRequestQueue.vue'
import CoordinatorWeekPanel from '@/features/dashboard/ui/components/CoordinatorWeekPanel.vue'
import DashboardActivity from '@/features/dashboard/ui/components/DashboardActivity.vue'
import DashboardBarList from '@/features/dashboard/ui/components/DashboardBarList.vue'
import DashboardCard from '@/features/dashboard/ui/components/DashboardCard.vue'
import DashboardDonut from '@/features/dashboard/ui/components/DashboardDonut.vue'
import DashboardHero from '@/features/dashboard/ui/components/DashboardHero.vue'
import DashboardReadiness from '@/features/dashboard/ui/components/DashboardReadiness.vue'
import DashboardStatTile from '@/features/dashboard/ui/components/DashboardStatTile.vue'
import AccountGlance from '@/features/account/ui/components/AccountGlance.vue'
import InstructorAvailabilityPanel from '@/features/dashboard/ui/components/InstructorAvailabilityPanel.vue'
import InstructorLoadPanel from '@/features/dashboard/ui/components/InstructorLoadPanel.vue'
import InstructorTodayPanel from '@/features/dashboard/ui/components/InstructorTodayPanel.vue'
import StudentMarksPanel from '@/features/dashboard/ui/components/StudentMarksPanel.vue'
import StudentTodayPanel from '@/features/dashboard/ui/components/StudentTodayPanel.vue'
import ExamsQueuePanel from '@/features/dashboard/ui/components/ExamsQueuePanel.vue'
import ManagementHealthPanel from '@/features/dashboard/ui/components/ManagementHealthPanel.vue'
import ManagementLoadPanel from '@/features/dashboard/ui/components/ManagementLoadPanel.vue'
import ManagementPulsePanel from '@/features/dashboard/ui/components/ManagementPulsePanel.vue'
import ManagementWeekPanel from '@/features/dashboard/ui/components/ManagementWeekPanel.vue'
import { normalizeOverview } from '@/features/management-reports/lib/managementWeek'
import { useSidebarNavigation } from '@/features/navigation/model/composables/useSidebarNavigation'
import { roleName } from '@/lib/roleLabels'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.dashboard.coordinator'
const IKEY = 'pages.dashboard.instructor'
const SKEY = 'pages.dashboard.student'
const XKEY = 'pages.dashboard.exams'
const MKEY = 'pages.dashboard.management'

const { t } = useI18n()
const { visibleSections } = useSidebarNavigation()
const authStore = useAuthStore()

/**
 * Which home screen this is.
 *
 * Only the admin role holds audit_logs.view, and every panel of the admin view
 * is built from /admin endpoints. A coordinator may call none of them, so they
 * used to be shown a greeting and a row of shortcuts and nothing else — and
 * each visit fired a dozen requests that could only be refused. The two views
 * therefore load different data, and only the one being shown loads at all.
 */
const isAdminView = authStore.hasPermission('audit_logs.view')
// Building timetables, not reading them: the academic-affairs officer reads
// schedules too, but none of the coordinator's queues is theirs to load.
const isCoordinatorView =
  !isAdminView &&
  (authStore.hasPermission('schedules.create') || authStore.hasPermission('lecture_requests.view'))
const isInstructorView =
  !isAdminView &&
  !isCoordinatorView &&
  (authStore.hasPermission('instructor.schedule.view') ||
    authStore.hasPermission('instructor_availability.view'))
// A student holds none of the above, and used to fall past every branch.
const isStudentView =
  !isAdminView &&
  !isCoordinatorView &&
  !isInstructorView &&
  (authStore.hasPermission('student.schedule.view') ||
    authStore.hasPermission('student.grades.view'))
// The exams office holds none of the above either.
const isExamsView =
  !isAdminView &&
  !isCoordinatorView &&
  !isInstructorView &&
  !isStudentView &&
  (authStore.hasPermission('exam_sessions.view') || authStore.hasPermission('exam_grades.view'))
// Senior management holds none of the above: three read permissions and the
// six reports.* are the whole of it.
const isManagementView =
  !isAdminView &&
  !isCoordinatorView &&
  !isInstructorView &&
  !isStudentView &&
  !isExamsView &&
  (authStore.hasPermission('reports.classroom_occupancy') ||
    authStore.hasPermission('reports.study_hours') ||
    authStore.hasPermission('reports.peak_periods') ||
    authStore.hasPermission('reports.lab_utilization') ||
    authStore.hasPermission('reports.resource_utilization') ||
    authStore.hasPermission('reports.compliance'))

// Every other role (a dean, a head of department, an officer whose screens
// arrive with their module) gets its account at a glance and its shortcuts.
const isGeneralView =
  !isAdminView &&
  !isCoordinatorView &&
  !isInstructorView &&
  !isStudentView &&
  !isExamsView &&
  !isManagementView

const adminData = isAdminView ? useAdminDashboard() : null
const coordinator = isCoordinatorView ? useCoordinatorDashboard() : null
const teacher = isInstructorView ? useInstructorDashboard() : null
const learner = isStudentView ? useStudentDashboard() : null
const officer = isExamsView ? useExamsOfficeDashboard() : null
const board = isManagementView ? useManagementDashboard() : null

/* The teacher's own week. */
const teachLoading = computed(() => teacher?.isLoading.value ?? false)
const teachError = computed(() => teacher?.hasError.value ?? false)
const teachEmpty = computed(() => teacher?.isEmpty.value ?? false)
const teachWeek = computed(
  () =>
    teacher?.week.value ?? {
      today: 'sun',
      todaysLectures: [],
      remainingToday: [],
      current: null,
      next: null,
      nextIsToday: false,
      perDay: [],
    },
)
const teachLoad = computed(
  () =>
    teacher?.workload.value ?? {
      lectures: 0,
      hours: 0,
      courses: 0,
      rooms: 0,
      students: 0,
      range: null,
      under: false,
      over: false,
      fill: 0,
    },
)
const teachAvailability = computed(
  () =>
    teacher?.availability.value ?? {
      declared: 0,
      preferred: 0,
      unavailable: 0,
      openHoursPerWeek: 0,
      free: 0,
      untouched: true,
    },
)
const teachRequests = computed(
  () => teacher?.requests.value ?? { total: 0, pending: 0, approved: 0, rejected: 0, waiting: [] },
)
const teachPublished = computed(() => teacher?.published.value ?? false)
const teachPrompts = computed(() => teacher?.prompts.value ?? [])
const teachFailed = computed(() => teacher?.failed.value ?? [])
const reloadTeacher = () => teacher?.reload()

/** Day names live in the shared block; every screen spells them the same way. */
const dayLabels = computed(() =>
  Object.fromEntries(
    ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'].map((day) => [day, t(`common.days.${day}`)]),
  ),
)

const nextDayLabel = computed(() =>
  teachWeek.value.next ? (dayLabels.value[teachWeek.value.next.day] ?? '') : '',
)

/* The student's own week, marks and standing. */
const studLoading = computed(() => learner?.isLoading.value ?? false)
const studError = computed(() => learner?.hasError.value ?? false)
const studEmpty = computed(() => learner?.isEmpty.value ?? false)
const studPublished = computed(() => learner?.published.value ?? false)
const studPrompts = computed(() => learner?.prompts.value ?? [])
const studFailed = computed(() => learner?.failed.value ?? [])
const reloadStudent = () => learner?.reload()
const studWeek = computed(
  () =>
    learner?.week.value ?? {
      today: 'sun',
      todaysLectures: [],
      remainingToday: [],
      current: null,
      next: null,
      nextIsToday: false,
      perDay: [],
    },
)
const studLoad = computed(
  () => learner?.workload.value ?? { lectures: 0, hours: 0, courses: 0, rooms: 0, students: 0 },
)
const studMarks = computed(
  () =>
    learner?.marks.value ?? {
      courses: 0,
      graded: 0,
      waiting: 0,
      average: null,
      best: null,
      rows: [],
    },
)
const studNextDayLabel = computed(() =>
  studWeek.value.next ? (dayLabels.value[studWeek.value.next.day] ?? '') : '',
)

const studentTiles = computed(() => [
  {
    key: 'today',
    icon: 'bi bi-calendar-day',
    value: studWeek.value.todaysLectures.length,
    label: t(`${SKEY}.stats.today`),
    hint: t(`${SKEY}.stats.todayHint`, { count: studWeek.value.remainingToday.length }),
    tint: 'var(--ot-brand-500)',
    to: { name: 'student-weekly-schedule' },
  },
  {
    key: 'hours',
    icon: 'bi bi-clock-history',
    value: studLoad.value.hours,
    label: t(`${SKEY}.stats.hours`),
    hint: t(`${SKEY}.stats.hoursHint`, { count: studWeek.value.perDay.length }),
    tint: 'var(--ot-cyan)',
    to: null,
  },
  {
    key: 'courses',
    icon: 'bi bi-journal-bookmark',
    value: studLoad.value.courses,
    label: t(`${SKEY}.stats.courses`),
    hint: t(`${SKEY}.stats.coursesHint`),
    tint: 'var(--ot-violet)',
    to: null,
  },
  {
    key: 'average',
    icon: 'bi bi-mortarboard',
    // An average over marks nobody has entered would be a lie; when none are
    // entered the tile says so in its hint instead.
    value: studMarks.value.average ?? 0,
    label: t(`${SKEY}.stats.average`),
    hint:
      studMarks.value.average !== null
        ? t(`${SKEY}.stats.averageHint`, { count: studMarks.value.graded })
        : t(`${SKEY}.stats.averageNone`),
    tint: 'var(--ot-emerald)',
    to: { name: 'student-grades' },
  },
])

/* The exams office's own term. */
const examLoading = computed(() => officer?.isLoading.value ?? false)
const examError = computed(() => officer?.hasError.value ?? false)
const examEmpty = computed(() => officer?.isEmpty.value ?? false)
const examPublished = computed(() => officer?.published.value ?? false)
const examPrompts = computed(() => officer?.prompts.value ?? [])
const examQueue = computed(() => officer?.queue.value ?? [])
const examReady = computed(() => officer?.readyToClose.value.length ?? 0)
const reloadExams = () => officer?.reload()
const examSummary = computed(
  () =>
    officer?.summary.value ?? {
      sessions: 0,
      sections: 0,
      closed: 0,
      open: 0,
      students: 0,
      graded: 0,
      remaining: 0,
      progress: 0,
    },
)

const examsTiles = computed(() => [
  {
    key: 'sittings',
    icon: 'bi bi-clipboard',
    value: examSummary.value.sessions,
    label: t(`${XKEY}.stats.sittings`),
    hint: t(`${XKEY}.stats.sittingsNote`, { count: examSummary.value.sections }),
    tint: 'var(--ot-brand-500)',
    to: { name: 'exams-dashboard' },
  },
  {
    key: 'remaining',
    icon: 'bi bi-hourglass-split',
    value: examSummary.value.remaining,
    label: t(`${XKEY}.stats.remaining`),
    hint: t(`${XKEY}.stats.remainingNote`),
    tint: examSummary.value.remaining > 0 ? 'var(--ot-amber)' : 'var(--ot-emerald)',
    to: { name: 'exams-dashboard' },
  },
  {
    key: 'closed',
    icon: 'bi bi-lock',
    value: examSummary.value.closed,
    label: t(`${XKEY}.stats.closed`),
    hint: t(`${XKEY}.stats.closedNote`, { count: examSummary.value.sessions }),
    tint: 'var(--ot-emerald)',
    to: null,
  },
  {
    key: 'students',
    icon: 'bi bi-people',
    value: examSummary.value.students,
    label: t(`${XKEY}.stats.students`),
    hint: t(`${XKEY}.stats.studentsNote`),
    tint: 'var(--ot-cyan)',
    to: null,
  },
])

/* Senior management's reading of the institution's week. */
const mgmtLoading = computed(() => board?.isLoading.value ?? false)
const mgmtError = computed(() => board?.hasError.value ?? false)
const mgmtNote = computed(() => board?.stateNote.value ?? '')
const mgmtWeek = computed(() => board?.week.value ?? [])
const mgmtPeak = computed(() => board?.weekPeak.value ?? 0)
const mgmtFindings = computed(() => board?.findings.value ?? [])
const reloadManagement = () => board?.reload()
const mgmtView = computed(() => board?.view.value ?? normalizeOverview(null))

const managementTiles = computed(() => {
  const view = mgmtView.value
  return [
    {
      key: 'hours',
      icon: 'bi bi-clock-history',
      value: Math.round(view.totals.weeklyHours),
      label: t(`${MKEY}.stats.hours`),
      hint: t(`${MKEY}.stats.hoursNote`, { count: view.totals.sessions }),
      tint: 'var(--ot-brand-500)',
      to: { name: 'management-reports', query: { focus: 'week' } },
    },
    {
      key: 'rooms',
      icon: 'bi bi-building',
      value: view.occupancy.usedRooms,
      label: t(`${MKEY}.stats.rooms`),
      hint: view.occupancy.idleRooms
        ? t(`${MKEY}.stats.roomsIdle`, { count: view.occupancy.idleRooms })
        : t(`${MKEY}.stats.roomsAll`, { count: view.occupancy.totalRooms }),
      tint: view.occupancy.idleRooms ? 'var(--ot-amber)' : 'var(--ot-emerald)',
      to: { name: 'management-reports', query: { focus: 'rooms' } },
    },
    {
      key: 'conflicts',
      icon: 'bi bi-exclamation-diamond',
      value: view.compliance.total,
      label: t(`${MKEY}.stats.conflicts`),
      hint: view.compliance.total
        ? t(`${MKEY}.stats.conflictsNote`)
        : t(`${MKEY}.stats.conflictsClear`),
      tint: view.compliance.total ? 'var(--ot-amber)' : 'var(--ot-emerald)',
      to: { name: 'management-reports', query: { focus: 'compliance' } },
    },
    {
      key: 'staff',
      icon: 'bi bi-people',
      value: view.instructors.teaching,
      label: t(`${MKEY}.stats.staff`),
      hint: t(`${MKEY}.stats.staffNote`, { count: view.instructors.total }),
      tint: 'var(--ot-cyan)',
      to: null,
    },
  ]
})

/** The four numbers a teacher opens this page to see. */
const instructorTiles = computed(() => [
  {
    key: 'today',
    icon: 'bi bi-calendar-day',
    value: teachWeek.value.todaysLectures.length,
    label: t(`${IKEY}.stats.today`),
    hint: t(`${IKEY}.stats.todayHint`, { count: teachWeek.value.remainingToday.length }),
    tint: 'var(--ot-brand-500)',
    to: { name: 'instructor-weekly-schedule' },
  },
  {
    key: 'hours',
    icon: 'bi bi-clock-history',
    value: teachLoad.value.hours,
    label: t(`${IKEY}.stats.hours`),
    hint: teachLoad.value.range
      ? t(`${IKEY}.stats.hoursHint`, {
          min: teachLoad.value.range.min,
          max: teachLoad.value.range.max,
        })
      : t(`${IKEY}.stats.hoursNoRange`),
    tint: teachLoad.value.over ? 'var(--ot-amber)' : 'var(--ot-emerald)',
    to: null,
  },
  {
    key: 'students',
    icon: 'bi bi-people-fill',
    value: teachLoad.value.students,
    label: t(`${IKEY}.stats.students`),
    hint: t(`${IKEY}.stats.studentsHint`, { count: teachLoad.value.courses }),
    tint: 'var(--ot-cyan)',
    to: null,
  },
  {
    key: 'requests',
    icon: 'bi bi-envelope-paper',
    value: teachRequests.value.pending,
    label: t(`${IKEY}.stats.requests`),
    hint: t(`${IKEY}.stats.requestsHint`, { count: teachRequests.value.total }),
    tint: teachRequests.value.pending > 0 ? 'var(--ot-amber)' : 'var(--ot-emerald)',
    to: { name: 'instructor-lecture-requests' },
  },
])

/* The admin panels read these; they stay empty when the admin view is not shown. */
const totals = computed(() => adminData?.totals.value ?? null)
const usersByRole = computed(() => adminData?.usersByRole.value ?? [])
const roomsByType = computed(() => adminData?.roomsByType.value ?? [])
const yearLevels = computed(() => adminData?.yearLevels.value ?? [])
const readiness = computed(() => adminData?.readiness.value ?? [])
const readinessScore = computed(() => adminData?.readinessScore.value ?? 0)
const activity = computed(() => adminData?.activity.value ?? [])

/* Whichever view is showing, the hero names the same term. */
const term = computed(
  () =>
    adminData?.term.value ??
    coordinator?.term.value ??
    teacher?.term.value ??
    learner?.term.value ??
    officer?.term.value ??
    board?.term.value ??
    null,
)

/* And names whose home screen this is; the admin wording is the default. */
const heroBadge = computed(() => {
  if (isCoordinatorView) return t(`${KEY}.badge`)
  if (isInstructorView) return t(`${IKEY}.badge`)
  if (isStudentView) return t(`${SKEY}.badge`)
  if (isExamsView) return t(`${XKEY}.badge`)
  if (isManagementView) return t(`${MKEY}.badge`)
  // Any other role names itself rather than borrowing the admin's wording.
  if (isGeneralView) return roleName(authStore.activeRole ?? authStore.role)
  return ''
})
const heroSubtitle = computed(() => {
  if (isCoordinatorView) return t(`${KEY}.subtitle`)
  if (isInstructorView) return t(`${IKEY}.subtitle`)
  if (isStudentView) return t(`${SKEY}.subtitle`)
  if (isExamsView) return t(`${XKEY}.subtitle`)
  if (isManagementView) return t(`${MKEY}.subtitle`)
  if (isGeneralView) return t('pages.dashboard.general.heroSubtitle')
  return ''
})

/* The coordinator's own numbers. */
const coordLoading = computed(() => coordinator?.isLoading.value ?? false)
const coordError = computed(() => coordinator?.hasError.value ?? false)
const week = computed(
  () =>
    coordinator?.week.value ?? {
      slots: [],
      dayCount: 0,
      blockedStarts: 0,
      teachingHoursPerDay: 0,
      teachingHoursPerWeek: 0,
    },
)
const capacity = computed(
  () => coordinator?.capacity.value ?? { hours: 0, needed: 0, short: false },
)
const rooms = computed(() => coordinator?.rooms.value ?? { inService: 0, seats: 0 })
const courseTotals = computed(
  () => coordinator?.courses.value ?? { total: 0, sections: 0, sectionsWithoutInstructor: 0 },
)
const requests = computed(
  () => coordinator?.requests.value ?? { pending: 0, waiting: [], apologies: 0, makeups: 0 },
)
const plans = computed(
  () => coordinator?.plans.value ?? { total: 0, published: 0, drafts: 0, current: null },
)
const coordReadiness = computed(() => coordinator?.readiness.value ?? [])
const coordScore = computed(() => coordinator?.readinessScore.value ?? 0)
const failedSources = computed(() => coordinator?.failed.value ?? [])
const reloadCoordinator = () => coordinator?.reload()

/**
 * Nothing at all came back — no rooms, no courses, no requests, no timetable.
 * Four zeroes and empty panels read as a broken screen, so it says so instead.
 */
const coordEmpty = computed(() => coordinator?.isEmpty.value ?? false)

/** The four numbers a coordinator opens this page to see. */
const coordinatorTiles = computed(() => [
  {
    key: 'pending',
    icon: 'bi bi-inbox-fill',
    value: requests.value.pending,
    label: t(`${KEY}.stats.pending`),
    hint: t(`${KEY}.stats.pendingHint`),
    tint: requests.value.pending > 0 ? 'var(--ot-amber)' : 'var(--ot-emerald)',
    to: { name: 'coordinator-lecture-requests' },
  },
  {
    key: 'rooms',
    icon: 'bi bi-door-open-fill',
    value: rooms.value.inService,
    label: t(`${KEY}.stats.rooms`),
    hint: t(`${KEY}.stats.roomsHint`, { seats: rooms.value.seats }),
    tint: 'var(--ot-cyan)',
    to: null,
  },
  {
    key: 'unstaffed',
    icon: 'bi bi-person-x-fill',
    value: courseTotals.value.sectionsWithoutInstructor,
    label: t(`${KEY}.stats.unstaffed`),
    hint: t(`${KEY}.stats.unstaffedHint`),
    tint:
      courseTotals.value.sectionsWithoutInstructor > 0 ? 'var(--ot-danger)' : 'var(--ot-emerald)',
    to: null,
  },
  {
    key: 'places',
    icon: 'bi bi-hourglass-split',
    value: week.value.teachingHoursPerWeek,
    label: t(`${KEY}.stats.places`),
    hint: t(`${KEY}.stats.placesHint`, { days: week.value.dayCount }),
    tint: 'var(--ot-brand-500)',
    to: { name: 'coordinator-weekly-schedule' },
  },
])

const ROLE_TINTS = {
  admin: 'var(--ot-danger)',
  coordinator: 'var(--ot-brand-500)',
  instructor: 'var(--ot-emerald)',
  student: 'var(--ot-cyan)',
  executive: 'var(--ot-violet)',
  exam_officer: 'var(--ot-pink)',
}

const ROOM_TINTS = {
  hall: 'var(--ot-brand-500)',
  class: 'var(--ot-cyan)',
  lab: 'var(--ot-violet)',
}

const ROOM_ICONS = {
  hall: 'bi bi-building',
  class: 'bi bi-door-closed',
  lab: 'bi bi-cpu',
}

const tiles = computed(() => [
  {
    key: 'users',
    icon: 'bi bi-people-fill',
    value: totals.value?.users ?? 0,
    label: t('pages.dashboard.stats.users'),
    hint: t('pages.dashboard.stats.usersHint'),
    tint: 'var(--ot-brand-500)',
    to: { name: 'users-management' },
  },
  {
    key: 'instructors',
    icon: 'bi bi-person-badge-fill',
    value: totals.value?.instructors ?? 0,
    label: t('pages.dashboard.stats.instructors'),
    hint: t('pages.dashboard.stats.instructorsHint'),
    tint: 'var(--ot-emerald)',
    to: { name: 'instructors-management' },
  },
  {
    key: 'students',
    icon: 'bi bi-mortarboard-fill',
    value: totals.value?.students ?? 0,
    label: t('pages.dashboard.stats.students'),
    hint: t('pages.dashboard.stats.studentsHint'),
    tint: 'var(--ot-cyan)',
    to: { name: 'students-management' },
  },
  {
    key: 'courses',
    icon: 'bi bi-journal-richtext',
    value: totals.value?.courses ?? 0,
    label: t('pages.dashboard.stats.courses'),
    hint: t('pages.dashboard.stats.coursesHint', { sections: totals.value?.sections ?? 0 }),
    tint: 'var(--ot-violet)',
    to: { name: 'courses-management' },
  },
  {
    key: 'rooms',
    icon: 'bi bi-door-open-fill',
    value: totals.value?.rooms ?? 0,
    label: t('pages.dashboard.stats.rooms'),
    hint: t('pages.dashboard.stats.roomsHint', { seats: totals.value?.seats ?? 0 }),
    tint: 'var(--ot-amber)',
    to: { name: 'rooms-management' },
  },
])

const roleSegments = computed(() =>
  usersByRole.value.map((row) => ({
    key: row.key,
    label: t(`roles.${row.key}`),
    value: row.count,
    color: ROLE_TINTS[row.key] || 'var(--ot-brand-400)',
  })),
)

const capacityRows = computed(() =>
  roomsByType.value.map((row) => ({
    key: row.key,
    label: t(`pages.dashboard.capacity.types.${row.key}`),
    value: row.seats,
    suffix: t('pages.dashboard.capacity.seats'),
    color: ROOM_TINTS[row.key],
    icon: ROOM_ICONS[row.key],
    note: `${row.count} ${t('pages.dashboard.capacity.rooms')}`,
  })),
)

const yearRows = computed(() =>
  yearLevels.value.map((row) => ({
    key: `y${row.year}`,
    label: t('pages.dashboard.yearLevels.year', { n: row.year }),
    value: row.count,
    color: 'var(--ot-brand-500)',
  })),
)

const quickItems = computed(() => {
  const system = visibleSections.value.find((s) => s.id === 'system')?.items ?? []
  const home = (visibleSections.value.find((s) => s.id === 'home')?.items ?? []).filter(
    (item) => item.routeName !== 'dashboard',
  )
  return [...system, ...home]
})
</script>

<style scoped>
.dash {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(14px, 1.6vw, 22px);
  width: 100%;
  padding-bottom: var(--ot-s-6);
}

/* ---- Tiles ------------------------------------------------------------- */

.dash__tiles {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: clamp(12px, 1.2vw, 18px);
}

/*
 * The coordinator has four headline numbers rather than five, so it steps
 * 4 → 2 → 1 on its own. The selector is doubled on purpose: the five-tile
 * ladder below is written for .dash__tiles at the same specificity and appears
 * later in this sheet, so a single class here lost to it and left three tiles
 * on one row with a fourth stranded beside a gap at everyday laptop widths.
 */
.dash__tiles.dash__tiles--four {
  grid-template-columns: repeat(4, minmax(0, 1fr));
}

@media (max-width: 1100px) {
  .dash__tiles.dash__tiles--four {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 520px) {
  .dash__tiles.dash__tiles--four {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 1300px) {
  .dash__tiles {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 720px) {
  .dash__tiles {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 420px) {
  .dash__tiles {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* ---- Grids -------------------------------------------------------------- */

.dash__grid {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(14px, 1.6vw, 22px);
}

.dash__grid--three {
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.dash__grid--split {
  grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
}

@media (max-width: 1100px) {
  .dash__grid--three,
  .dash__grid--split {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* ---- Population --------------------------------------------------------- */

.population {
  display: flex;
  align-items: center;
  gap: clamp(14px, 2vw, 26px);
  flex-wrap: wrap;
}

.legend {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 7px;
  flex: 1;
  min-width: 150px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.legend li {
  display: flex;
  align-items: center;
  gap: 9px;
  font-size: var(--ot-t-xs);
  animation: legend-in 520ms var(--ot-ease-out) both calc(300ms + var(--i) * 70ms);
}

@keyframes legend-in {
  0% {
    opacity: 0;
    transform: translateY(6px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

.legend__swatch {
  width: 9px;
  height: 9px;
  border-radius: 3px;
  flex-shrink: 0;
}

.legend__label {
  flex: 1;
  min-width: 0;
  color: var(--ot-text-muted);
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.legend__value {
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.seat-total {
  font-size: var(--ot-t-lg);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-brand-600);
  white-space: nowrap;
}

.seat-total small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  margin-inline-start: 4px;
}

.card-link {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-brand-600);
  text-decoration: none;
  white-space: nowrap;
  transition: color var(--ot-d-fast) var(--ot-ease);
}

.card-link:hover {
  color: var(--ot-brand-700);
}

.card-link i {
  font-size: 17px;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='rtl'] .card-link i {
  transform: rotate(180deg);
}

.card-link:hover i {
  transform: translateX(3px);
}

html[dir='rtl'] .card-link:hover i {
  transform: translateX(-3px) rotate(180deg);
}

/* ---- What needs doing, each one a way to go and do it --------------------- */

.prompts {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.prompt {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding: 11px 16px;
  border: 1px solid color-mix(in srgb, var(--ot-brand-500) 22%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-brand-500) 6%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.prompt > i {
  flex: none;
  font-size: 14px;
  color: var(--ot-brand-600);
}

.prompt > span {
  flex: 1;
  min-width: 0;
  line-height: 1.5;
}

.prompt__go,
.cempty__link {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 2px;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-brand-600);
  text-decoration: none;
  white-space: nowrap;
}

.prompt__go:hover,
.cempty__link:hover {
  color: var(--ot-brand-700);
}

.cempty__link i {
  font-size: 17px;
}

html[dir='rtl'] .cempty__link i {
  transform: rotate(180deg);
}

/* ---- Coordinator: loading, failure, partial ------------------------------- */

.skel-tile {
  height: 96px;
  border-radius: var(--ot-r-lg);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 25%,
    color-mix(in srgb, var(--ot-surface-3) 55%, #fff) 37%,
    var(--ot-surface-3) 63%
  );
  background-size: 400% 100%;
  animation: tile-shimmer 1.5s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

@keyframes tile-shimmer {
  from {
    background-position: 100% 0;
  }
  to {
    background-position: 0 0;
  }
}

.cfail {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 48px 24px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  text-align: center;
}

.cfail__icon {
  display: grid;
  place-items: center;
  width: 52px;
  height: 52px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 20px;
}

.cfail__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.cfail__text {
  margin: 0 0 6px;
  max-width: 44ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

.cfail__retry {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  height: 36px;
  padding: 0 16px;
  border: 1px solid var(--ot-border-strong);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.cfail__retry:hover {
  background: var(--ot-surface-2);
}

.cfail__retry:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.cnote {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0;
  padding: 10px 16px;
  border: 1px solid color-mix(in srgb, var(--ot-amber) 30%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-amber) 8%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #92400e;
}

/* A system with nothing in it yet, which is a state and not a failure. */
.cempty {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 52px 24px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  text-align: center;
}

.cempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.cempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.cempty__text {
  margin: 0;
  max-width: 46ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

/* ---- Quick actions ------------------------------------------------------- */

.quick {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
  gap: 10px;
}

.quick__item {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 11px 13px;
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
  text-decoration: none;
  color: var(--ot-text-muted);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    border-color var(--ot-d-base) var(--ot-ease),
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
  animation: quick-in 520ms var(--ot-ease-out) both calc(120ms + var(--i) * 40ms);
}

@keyframes quick-in {
  0% {
    opacity: 0;
    transform: scale(0.95);
  }
  100% {
    opacity: 1;
    transform: scale(1);
  }
}

.quick__item:hover {
  transform: translateY(-3px);
  border-color: var(--ot-brand-300);
  background: var(--ot-surface);
  color: var(--ot-text);
}

.quick__icon {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  flex-shrink: 0;
  border-radius: 9px;
  background: rgba(109, 94, 252, 0.1);
  color: var(--ot-brand-600);
  font-size: 13px;
}

.quick__label {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.quick__go {
  font-size: 17px;
  color: var(--ot-brand-500);
  opacity: 0;
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

html[dir='rtl'] .quick__go {
  transform: rotate(180deg);
}

.quick__item:hover .quick__go {
  opacity: 1;
}

@media (prefers-reduced-motion: reduce) {
  .legend li,
  .quick__item {
    animation: none;
  }

  .quick__item:hover {
    transform: none;
  }
}
</style>
