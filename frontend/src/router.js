import { createRouter, createWebHistory } from 'vue-router'
import { restore, session } from './api'

const admin = { level: 'admin' }
const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/connexion', component: () => import('./views/LoginView.vue'), meta: { public: true } },
    { path: '/lecteur', component: () => import('./views/ReaderView.vue'), meta: { public: true } },
    { path: '/ouvrir/:type([a-z]+)/:id(\\d+)', component: () => import('./views/OpenView.vue'), meta: { open: true } },
    { path: '/projection/:id', component: () => import('./views/ProjectionView.vue'), meta: { level: 'leader' } },
    { path: '/application', component: () => import('./views/UseAppView.vue'), meta: { level: 'any' } },
    {
      path: '/', component: () => import('./views/LayoutView.vue'), meta: { level: 'leader' },
      children: [
        { path: '', component: () => import('./views/DashboardView.vue'), meta: admin },
        { path: 'comptes', component: () => import('./views/UsersView.vue'), meta: admin },
        { path: 'membres', component: () => import('./views/MembersView.vue') },
        { path: 'anniversaires', component: () => import('./views/BirthdaysView.vue') },
        { path: 'departements', component: () => import('./views/DepartmentsView.vue'), meta: admin },
        { path: 'annonces', component: () => import('./views/AnnouncementsView.vue') },
        { path: 'programmes', component: () => import('./views/ProgramsView.vue') },
        { path: 'versets', component: () => import('./views/VersesView.vue'), meta: admin },
        { path: 'bibliotheque', component: () => import('./views/ResourcesView.vue'), meta: admin },
        { path: 'musique', component: () => import('./views/SongsView.vue') },
        { path: 'discussions', component: () => import('./views/GroupsView.vue') },
        { path: 'notifications', component: () => import('./views/NotificationsView.vue'), meta: admin },
        { path: 'journal', component: () => import('./views/AuditView.vue'), meta: admin },
        { path: 'reglages', component: () => import('./views/SettingsView.vue'), meta: { level: 'super' } },
        { path: 'compte', component: () => import('./views/AccountView.vue') },
      ],
    },
    { path: '/:all(.*)*', redirect: '/' },
  ],
})

router.beforeEach(async (to) => {
  if (to.path === '/lecteur') return
  await restore()
  if (to.meta.open) return
  const u = session.user
  if (to.meta.public) return u ? '/' : undefined
  if (!u) return '/connexion'
  if (to.meta.level === 'any') return
  if (!u.is_leader) return '/application'
  if ((to.meta.level === 'admin' && !u.is_admin) || (to.meta.level === 'super' && !u.is_super)) return '/annonces'
})

export default router
