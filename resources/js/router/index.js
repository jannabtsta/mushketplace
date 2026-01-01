import AppLayout from '@/layout/AppLayout.vue';
import { createRouter, createWebHistory } from 'vue-router';
import ForgotPassword from '@/views/ForgotPassword.vue';

const router = createRouter({
    history: createWebHistory(),
    routes: [
        {
            path: '/',
            component: AppLayout,
            children: [
                {
                    path: '/',
                    name: 'dashboard',
                    component: () => import('@/views/Dashboard.vue')
                },
                {
                    path: '/consumer/dashboard',
                    name: 'consumerDashboard',
                    component: () => import('@/views/consumer/ConsumerDashboard.vue')
                },
                {
                    path: '/consumer/preorder',
                    name: 'preorder',
                    component: () => import('@/views/consumer/PreOrder.vue')
                },
                {
                    path: '/consumer/myorders', // CHANGED from /myorders
                    name: 'myorders',
                    component: () => import('@/views/consumer/MyOrders.vue')
                },
               
               
                {
                    path: '/admin/adminorderreceived',
                    name: 'adminorderreceived',
                    component: () => import('@/views/admin/AdminOrderReceived.vue')
                },
                {
                    path: '/admin/home',
                    name: 'adminhome',
                    component: () => import('@/views/admin/AdminHome.vue'),
                    meta: { requiresAdmin: true }
                },
                {
                    path: '/admin/addstock',
                    name: 'addstock',
                    component: () => import('@/views/admin/AddStock.vue')
                },
                {
                    path: '/admin/item-masters',
                    name: 'itemmasters',
                    component: () => import('@/views/admin/ItemMasters.vue')
                },
                {
                    path: '/admin/rider-referral',
                    name: 'riderReferral',
                    component: () => import('@/views/admin/AddRiderReferral.vue'),
                    meta: { requiresAdmin: true }
                },
                {
                    path: '/admin/farmerorderpost',
                    name: 'farmerorderpost',
                    component: () => import('@/views/admin/FarmerOrderPost.vue')
                },
                {
                    path: '/admin/manage-admins',
                    name: 'manageAdmins',
                    component: () => import('@/views/admin/AdminsManagement.vue'),
                    meta: { requiresSuperAdmin: true }
                },
                // NEW: Manage Riders (copy of Manage Admins, but rider invite)
                {
                    path: '/admin/manage-riders',
                    name: 'manageRiders',
                    component: () => import('@/views/admin/ManageRiders.vue'),
                    meta: { requiresSuperAdmin: true }
                },
                {
                    path: '/admin/gcash',
                    name: 'adminGcash',
                    component: () => import('@/views/admin/GcashUpload.vue'),
                    meta: { requiresSuperAdmin: true }
                },
                {
                    path: '/admin/gcash-requests',
                    name: 'adminGcashRequests',
                    component: () => import('@/views/admin/GcashPending.vue'),
                    meta: { requiresSuperAdmin: true }
                },
                {
                    path: '/admin/farmer-details/add',
                    name: 'addFarmerDetail',
                    component: () => import('@/views/admin/AddFarmerDetail.vue')
                },
                {
                    path: '/admin/adminorderstatus',
                    name: 'adminorderstatus',
                    component: () => import('@/views/admin/AdminOrderStatus.vue')
                },
                {
                    path: '/admin/order-status',
                    name: 'adminOrderStatus',
                    component: () => import('@/views/admin/AdminOrderStatus.vue'),
                    meta: { requiresAdmin: true }
                },
                {
                    path: '/admin/delivery-rates',
                    name: 'adminDeliveryRates',
                    component: () => import('@/views/admin/DeliveryRates.vue'),
                    meta: { requiresAdmin: true }
                },
                {
                    path: '/admin/refunds',
                    name: 'adminRefunds',
                    component: () => import('@/views/admin/AdminRefunds.vue'),
                    meta: { requiresAdmin: true }
                },
                {
                    path: '/rider/dashboard',
                    name: 'riderDashboard',
                    component: () => import('@/views/rider/RiderHome.vue')
                },
                {
                    path: '/rider/active-orders',
                    name: 'riderActiveOrders',
                    component: () => import('@/views/rider/RiderDashboard.vue'),
                    meta: { riderView: 'active' }
                },
                {
                    path: '/rider/order-history',
                    name: 'riderOrderHistory',
                    component: () => import('@/views/rider/RiderDashboard.vue'),
                    meta: { riderView: 'history' }
                },
                { path: '/rider-dashboard', redirect: { name: 'riderActiveOrders' } },

                {
                    path: '/admin/manage-people',
                    name: 'managePeople',
                    component: () => import('@/views/admin/AdminPeople.vue'),
                    meta: { requiresAdmin: true }
                },
                  {
                    path: '/userprofile',
                    name: 'userprofile',
                    component: () => import('@/views/UserProfile.vue'),
                  
                },
                // NEW: full-page chat
                {
                    path: '/chat',
                    name: 'chat',
                    component: () => import('@/views/Chat.vue'),
                    meta: { requiresAuth: true }
                },
                {
                    path: '/consumer/terms',
                    name: 'consumerTerms',
                    component: () => import('@/components/TermsAndConditionsContent.vue'),
                    meta: { requiresAuth: true }
                },
                // NEW: rider must complete details first (used after invited login redirect)
                {
                    path: '/rider/onboarding',
                    name: 'riderOnboarding',
                    component: () => import('@/views/rider/RiderOnboarding.vue'),
                    meta: { requiresAuth: true, requiresRider: true }
                }
            ]
        },
        {
            path: '/login',
            name: 'login',
            component: () => import('@/views/Login.vue')
        },
        {
            path: '/register',
            name: 'register',
            component: () => import('@/views/register/Register.vue')
        },
        {
            path: '/final-registration',
            name: 'final-register',
            component: () => import('@/views/register/Registration.vue')
        },
        {
            path: '/register/final-register-consumer',
            name: 'finalRegisterConsumer',
            component: () => import('@/views/register/FinalRegisterConsumer.vue')
        },
        {
            path: '/register/final/final-register-rider',
            name: 'finalRegisterRider',
            component: () => import('@/views/register/FinalRegisterRider.vue')
        },

        {
            path: '/changepassword',
            name: 'changepassword ',
            component: ForgotPassword
        },

        {
            path: '/landing',
            name: 'landing',
            component: () => import('@/views/pages/Landing.vue')
        },
        {
            path: '/forgot-password',
            name: 'forgot-password',
            component: ForgotPassword
        }
    ]
});

// Global guard to check admin role for routes that require it
router.beforeEach((to, from, next) => {
    const raw = localStorage.getItem('user');
    const user = raw ? JSON.parse(raw) : null;

    // NEW: simple auth gate
    if (to.meta?.requiresAuth) {
        const hasToken = !!localStorage.getItem('token');
        if (!user && !hasToken) return next({ name: 'login' });
    }

    // NEW: Redirect Dashboard to role-specific home
    if ((to.name === 'dashboard' || to.path === '/') && user) {
        if (user.role === 'admin' || user.role === 'superadmin') return next({ path: '/admin/home' });
        if (user.role === 'rider') return next({ name: 'riderDashboard' });
        if (user.role === 'consumer') return next({ name: 'consumerDashboard' });
    }

    if (to.meta?.requiresAdmin) {
        if (!user) return next({ name: 'login' });
        // allow both admin and superadmin
        if (user.role === 'admin' || user.role === 'superadmin') return next();
        return next({ name: 'dashboard' });
    }

    if (to.meta?.requiresSuperAdmin) {
        if (!user) return next({ name: 'login' });
        if (user.role === 'superadmin') return next();
        return next({ name: 'dashboard' });
    }

    // NEW: rider-only gate
    if (to.meta?.requiresRider) {
        if (!user) return next({ name: 'login' });
        if (user.role === 'rider') return next();
        return next({ name: 'dashboard' });
    }

    return next();
});

export default router;
