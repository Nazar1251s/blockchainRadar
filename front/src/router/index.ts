import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      name: 'login',
      component: () => import('../views/LoginView.vue')
    },
    {
      path: '/admin',
      component: () => import('../views/AdminView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
      children: [
        { path: '', name: 'admin', component: () => import('../views/admin/HomeView.vue') },
        { path: 'chains', name: 'chains', component: () => import('../views/admin/ChainsView.vue') },
        {
          path: 'addresses',
          name: 'addresses',
          component: () => import('../views/admin/TrackedAddressesView.vue'),
        },
        {
          path: 'transactions',
          name: 'transactions',
          component: () => import('../views/admin/TransactionsView.vue'),
        },
        {
          path: 'proxies',
          name: 'proxies',
          component: () => import('../views/admin/ProxiesView.vue'),
        },
        {
          path: 'cryptoapis',
          name: 'cryptoapis',
          component: () => import('../views/admin/CryptoapisView.vue'),
        },
        {
          path: 'white-list',
          name: 'white-list',
          component: () => import('../views/admin/WhiteListView.vue'),
        },
        {
          path: 'system-logs',
          name: 'system-logs',
          component: () => import('../views/admin/SystemLogsView.vue'),
        },
      ],
    },
    {
      path: '/forbidden',
      name: 'forbidden',
      component: () => import('../views/ForbiddenView.vue'),
      meta: { requiresAuth: true },
    },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()
  if (!auth.ready) await auth.fetchUser()
  if (to.meta.requiresAuth && !auth.user) return { name: 'login', query: { redirect: to.fullPath } }
  if (to.meta.requiresAdmin && !auth.isAdmin) return { name: 'forbidden' }
  if (to.name === 'login' && auth.user) return { name: 'admin' }
})

export default router
