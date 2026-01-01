<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue';
import { useRouter } from 'vue-router';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';

import AppMenuItem from './AppMenuItem.vue';

const model = ref([
    {
        label: 'Home',
        items: [{ label: 'Dashboard', icon: 'pi pi-fw pi-home', to: '/' }]
    }
]);

// Admin-specific menu (only shown for admin users)
const adminMenu = ref([
    {
        label: 'Admin',
        items: [
            { label: 'Admin Home', icon: 'pi pi-fw pi-cog', to: '/admin/home' },
            { label: 'Add Stock', icon: 'pi pi-fw pi-plus', to: '/admin/addstock' },
            { label: 'Add Farmer', icon: 'pi pi-fw pi-user-plus', to: '/admin/farmer-details/add' },
            { label: 'Add Rider Code', icon: 'pi pi-fw pi-ticket', to: '/admin/rider-referral' },
            { label: 'Item Masters', icon: 'pi pi-fw pi-folder', to: '/admin/item-masters' }
        ]
    }
]);

// Superadmin menu (includes admin items but without manage-admins now)
const superAdminMenu = ref([
    {
        label: 'Superadmin',
        items: [
            { label: 'Admin Home', icon: 'pi pi-fw pi-cog', to: '/admin/home' },
            { label: 'Add Stock', icon: 'pi pi-fw pi-plus', to: '/admin/addstock' },
            { label: 'Add Farmer', icon: 'pi pi-fw pi-user-plus', to: '/admin/farmer-details/add' },
            { label: 'Add Rider Code', icon: 'pi pi-fw pi-ticket', to: '/admin/rider-referral' },
            { label: 'Item Masters', icon: 'pi pi-fw pi-folder', to: '/admin/item-masters' }
        ]
    }
]);

// NEW: Order Management grouped menus
const orderManagementAdmin = ref([
    {
        label: 'Order Management',
        items: [
            { label: 'Order Status', icon: 'pi pi-fw pi-list', to: '/admin/order-status' },
            { label: 'Delivery Rates', icon: 'pi pi-fw pi-sliders-h', to: '/admin/delivery-rates' },
            { label: 'Revert Order Requests', icon: 'pi pi-fw pi-refresh', to: '/admin/refunds' }
        ]
    }
]);

const orderManagementSuper = ref([
    {
        label: 'Order Management',
        items: [
            { label: 'Pending GCash Requests', icon: 'pi pi-fw pi-image', to: '/admin/gcash-requests' },
            { label: 'Order Status', icon: 'pi pi-fw pi-list', to: '/admin/order-status' },
            { label: 'Delivery Rates', icon: 'pi pi-fw pi-sliders-h', to: '/admin/delivery-rates' },
            { label: 'Revert Order Requests', icon: 'pi pi-fw pi-refresh', to: '/admin/refunds' }
        ]
    }
]);

// Add My Orders and Place Order menu for consumers (not admin/superadmin)
const consumerMenu = ref([
    {
        label: 'Home',
        items: [{ label: 'Dashboard', icon: 'pi pi-fw pi-home', to: '/consumer/preorder' }]
    },
    {
        label: 'Orders',
        items: [
            { label: 'My Orders', icon: 'pi pi-fw pi-list', to: '/consumer/myorders' },
            { label: 'Place Order', icon: 'pi pi-fw pi-shopping-cart', to: '/consumer/preorder' },
            { label: 'Terms and Conditions', icon: 'pi pi-fw pi-file', to: '/consumer/terms' }
        ]
        
    }
    
]);

// NEW: Rider menu
const riderMenu = ref([
    {
        label: 'Home',
        items: [{ label: 'Dashboard', icon: 'pi pi-fw pi-home', to: '/rider/dashboard' }]
    },
    {
        label: 'Rider',
        items: [
            { label: 'Active Orders', icon: 'pi pi-fw pi-flag', to: '/rider/active-orders' },
            { label: 'Order History', icon: 'pi pi-fw pi-history', to: '/rider/order-history' }
        ]
    }
]);

const currentUser = ref(null);
const router = useRouter();
const toast = useToast();

function openProfile() {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    router.push({ name: 'userprofile' });
}

// Simple user menu (Profile) rendered for any logged-in user using the same AppMenuItem component
const userMenu = ref([
    {
        label: 'Account',
        items: [
            {
                label: 'Profile',
                icon: 'pi pi-fw pi-user',
                items: [
                    {
                        label: 'View Profile',
                        icon: 'pi pi-fw pi-user',
                        to: { name: 'userprofile' },
                        // ensure Authorization header is present before navigation
                        command: () => {
                            const t = localStorage.getItem('token');
                            if (t) axios.defaults.headers.common['Authorization'] = `Bearer ${t}`;
                            else delete axios.defaults.headers.common['Authorization'];
                        }
                    },
                    {
                        label: 'Update Password',
                        icon: 'pi pi-fw pi-key',
                        to: { name: 'changepassword' },
                        // ensure Authorization header is present before navigation
                        command: () => {
                            const t = localStorage.getItem('token');
                            if (t) axios.defaults.headers.common['Authorization'] = `Bearer ${t}`;
                            else delete axios.defaults.headers.common['Authorization'];
                        }
                    }
                ]
            }
        ]
    }
]);

function readUser() {
    const raw = localStorage.getItem('user');
    try {
        currentUser.value = raw ? JSON.parse(raw) : null;
    } catch (e) {
        currentUser.value = null;
    }
}

onMounted(() => {
    readUser();
    window.addEventListener('storage', readUser);
    window.addEventListener('user-changed', () => {
        readUser();
        // start polling if user switched to admin/superadmin and not started yet
        if (!refundsTimer && currentUser.value && (currentUser.value.role === 'admin' || currentUser.value.role === 'superadmin')) {
            fetchRefundCount();
            refundsTimer = setInterval(fetchRefundCount, 5000);
        }
    });
    window.addEventListener('user-changed', readUser);
});

onUnmounted(() => {
    window.removeEventListener('storage', readUser);
    window.removeEventListener('user-changed', readUser);
});

// User Management menu (now includes Manage Admins + Manage Riders)
const userManagementMenu = ref([
    {
        label: 'User Management',
        items: [
            { label: 'Manage People', icon: 'pi pi-fw pi-users', to: '/admin/manage-people' },
            { label: 'Manage Admins', icon: 'pi pi-fw pi-users', to: '/admin/manage-admins' },
            // NEW: Manage Riders (superadmin only)
            { label: 'Manage Riders', icon: 'pi pi-fw pi-users', to: '/admin/manage-riders' }
        ]
    }
]);

// NEW: only show Manage Admins/Riders to superadmin; keep Manage People for admin+superadmin
const userManagementMenuVisible = computed(() => {
    const role = currentUser.value?.role;
    if (!role) return [];
    const base = userManagementMenu.value?.[0];
    if (!base) return [];
    const items = (base.items || []).filter((it) => {
        if (it.to === '/admin/manage-admins' || it.to === '/admin/manage-riders') return role === 'superadmin';
        return true;
    });
    return [{ ...base, items }];
});



// NEW: Live pending refunds count (badge-like label) and notifications
const pendingRefundsCount = ref(0);
let refundsTimer = null;
let lastPending = 0;

// NEW: GCash pending requests live count
const pendingGcashCount = ref(0);
let gcashTimer = null;

// NEW: Active Orders count
const activeOrdersCount = ref(0);
let ordersTimer = null;

// NEW: chat count state
const chatCount = ref(0);

const setAuthHeader = () => {
    const t = localStorage.getItem('token');
    if (t) axios.defaults.headers.common['Authorization'] = `Bearer ${t}`;
    else delete axios.defaults.headers.common['Authorization'];
};

// NEW: shared Chat item (opens Chat.vue)
const chatMenu = ref([
    {
        label: 'Chat',
        items: [
            {
                label: 'Chat',
                icon: 'pi pi-fw pi-comments',
                to: '/chat',
                command: () => {
                    setAuthHeader();
                    // reset on open
                    chatCount.value = 0;
                    updateChatLabel();
                    try { window.dispatchEvent(new CustomEvent('chat-opened')); } catch {}
                }
            }
        ]
    }
]);

// CHANGED: updateRefundsLabel now targets Order Management menus too
const updateRefundsLabel = (count) => {
    const label = count > 0 ? `Revert Order Requests (${count})` : 'Revert Order Requests';
    const a = adminMenu.value?.[0]?.items?.find(i => i.to === '/admin/refunds');
    if (a) a.label = label;
    const s = superAdminMenu.value?.[0]?.items?.find(i => i.to === '/admin/refunds');
    if (s) s.label = label;

    const oa = orderManagementAdmin.value?.[0]?.items?.find(i => i.to === '/admin/refunds');
    if (oa) oa.label = label;
    const os = orderManagementSuper.value?.[0]?.items?.find(i => i.to === '/admin/refunds');
    if (os) os.label = label;
};

// NEW: update "Pending GCash Requests" label with count
const updateGcashLabel = (count) => {
    const label = count > 0 ? `Pending GCash Requests (${count})` : 'Pending GCash Requests';
    const os = orderManagementSuper.value?.[0]?.items?.find(i => i.to === '/admin/gcash-requests');
    if (os) os.label = label;
};

// NEW: update "Order Status" label with count in both admin and superadmin Order Management groups
const updateOrderStatusLabel = (count) => {
    const label = count > 0 ? `Order Status (${count})` : 'Order Status';
    const oa = orderManagementAdmin.value?.[0]?.items?.find(i => i.to === '/admin/order-status');
    if (oa) oa.label = label;
    const os = orderManagementSuper.value?.[0]?.items?.find(i => i.to === '/admin/order-status');
    if (os) os.label = label;
};

// NEW: update Chat label with count
const updateChatLabel = () => {
    const item = chatMenu.value?.[0]?.items?.find(i => i.to === '/chat');
    if (!item) return;
    item.label = chatCount.value > 0 ? `Chat (${chatCount.value})` : 'Chat';
};

const fetchRefundCount = async () => {
    try {
        setAuthHeader();
        const res = await axios.get('http://127.0.0.1:8000/api/admin/refunds/count');
        const pending = Number(res.data?.pending || 0);
        pendingRefundsCount.value = pending;
        updateRefundsLabel(pending);
        if (currentUser.value && (currentUser.value.role === 'admin' || currentUser.value.role === 'superadmin')) {
            if (pending > lastPending) {
                const diff = pending - lastPending;
                toast.add({
                    severity: 'info',
                    summary: 'New refund requests',
                    detail: diff === 1 ? '1 new refund requires review' : `${diff} new refunds require review`,
                    life: 3000
                });
            }
            lastPending = pending;
        }
    } catch (e) { /* silent */ }
};

// NEW: fetch count from existing list endpoint
const fetchGcashCount = async () => {
    try {
        setAuthHeader();
        const res = await axios.get('http://127.0.0.1:8000/api/gcash/requests');
        const count = Array.isArray(res.data) ? res.data.length : 0;
        pendingGcashCount.value = count;
        updateGcashLabel(count);
    } catch (e) { /* silent */ }
};

// NEW: fetch active orders count
const fetchActiveOrdersCount = async () => {
    try {
        setAuthHeader();
        const res = await axios.get('http://127.0.0.1:8000/api/admin/orders');
        const rows = Array.isArray(res.data) ? res.data : [];
        const active = rows.filter(o => String(o.status || '').toLowerCase() !== 'delivered').length;
        activeOrdersCount.value = active;
        updateOrderStatusLabel(active);
    } catch (e) { /* silent */ }
};

onMounted(() => {
    // Start polling only for admin/superadmin
    if (currentUser.value && (currentUser.value.role === 'admin' || currentUser.value.role === 'superadmin')) { // FIXED
        fetchRefundCount();
        refundsTimer = setInterval(fetchRefundCount, 5000);
    }

    // GCash polling for superadmin
    if (currentUser.value && currentUser.value.role === 'superadmin') {
        fetchGcashCount();
        gcashTimer = setInterval(fetchGcashCount, 5000);
    }

    // Active orders polling for admin and superadmin
    if (currentUser.value && (currentUser.value.role === 'admin' || currentUser.value.role === 'superadmin')) {
        fetchActiveOrdersCount();
        ordersTimer = setInterval(fetchActiveOrdersCount, 5000);
    }

    // ensure polling starts when user switches to admin/superadmin
    window.addEventListener('user-changed', () => {
        readUser();
        // start refunds polling
        if (!refundsTimer && currentUser.value && (currentUser.value.role === 'admin' || currentUser.value.role === 'superadmin')) {
            fetchRefundCount();
            refundsTimer = setInterval(fetchRefundCount, 5000);
        }
        // start gcash polling for superadmin
        if (!gcashTimer && currentUser.value && currentUser.value.role === 'superadmin') {
            fetchGcashCount();
            gcashTimer = setInterval(fetchGcashCount, 5000);
        }
        // start active orders polling when switching into admin/superadmin
        if (!ordersTimer && currentUser.value && (currentUser.value.role === 'admin' || currentUser.value.role === 'superadmin')) {
            fetchActiveOrdersCount();
            ordersTimer = setInterval(fetchActiveOrdersCount, 5000);
        }
    });

    // NEW: listen for chat events
    const onMessageReceived = (e) => {
        // increment only on receiver notification
        chatCount.value = Math.max(0, Number(chatCount.value) + 1);
        updateChatLabel();
    };
    const onOpened = () => {
        chatCount.value = 0;
        updateChatLabel();
    };

    // CHANGED: listen to 'chat-received' instead of 'chat-new-message'
    window.addEventListener('chat-received', onMessageReceived);
    window.addEventListener('chat-opened', onOpened);

    updateChatLabel();

    // cleanup
    onUnmounted(() => {
        window.removeEventListener('chat-received', onMessageReceived);
        window.removeEventListener('chat-opened', onOpened);
    });
});

onUnmounted(() => {
    if (refundsTimer) clearInterval(refundsTimer);
    if (gcashTimer) clearInterval(gcashTimer);
    if (ordersTimer) clearInterval(ordersTimer);
});
</script>

<template>
    <ul class="layout-menu">
        <template v-for="(item, i) in model" :key="item">
            <app-menu-item v-if="!item.separator && !(currentUser && (currentUser.role === 'consumer' || currentUser.role === 'rider'))" :item="item" :index="i"></app-menu-item>
            <li v-if="item.separator" class="menu-separator"></li>
        </template>

        <!-- User Management menu rendered for admin or superadmin (separate section) -->
        <template v-if="currentUser && (currentUser.role === 'admin' || currentUser.role === 'superadmin')">
            <template v-for="(item, i) in userManagementMenuVisible" :key="item">
                <app-menu-item v-if="!item.separator" :item="item" :index="i"></app-menu-item>
            </template>
        </template>

        <!-- admin menu rendered only when logged in user is admin -->
        <template v-if="currentUser && currentUser.role === 'admin'">
            <template v-for="(item, i) in adminMenu" :key="item">
                <app-menu-item v-if="!item.separator" :item="item" :index="i"></app-menu-item>
            </template>
            <!-- NEW: Order Management (admin) -->
            <template v-for="(item, i) in orderManagementAdmin" :key="'om-admin-'+i">
                <app-menu-item :item="item" :index="i"></app-menu-item>
            </template>
        </template>

        <!-- superadmin menu rendered only when logged in user is superadmin -->
        <template v-if="currentUser && currentUser.role === 'superadmin'">
            <template v-for="(item, i) in superAdminMenu" :key="item">
                <app-menu-item v-if="!item.separator" :item="item" :index="i"></app-menu-item>
            </template>
            <!-- NEW: Order Management (superadmin) -->
            <template v-for="(item, i) in orderManagementSuper" :key="'om-super-'+i">
                <app-menu-item :item="item" :index="i"></app-menu-item>
            </template>
        </template>

        <!-- NEW: rider menu rendered only when logged in user is rider -->
        <template v-if="currentUser && currentUser.role === 'rider'">
            <template v-for="(item, i) in riderMenu" :key="item">
                <app-menu-item v-if="!item.separator" :item="item" :index="i"></app-menu-item>
            </template>
        </template>

        <!-- CHANGED: consumer menu rendered only when user is consumer -->
        <template v-if="currentUser && currentUser.role === 'consumer'">
            <template v-for="(item, i) in consumerMenu" :key="item">
                <app-menu-item v-if="!item.separator" :item="item" :index="i"></app-menu-item>
            </template>
        </template>

        <!-- NEW: Chat tab for any logged-in user -->
        <template v-if="currentUser">
            <template v-for="(item, i) in chatMenu" :key="'chat-'+i">
                <app-menu-item v-if="!item.separator" :item="item" :index="i"></app-menu-item>
            </template>
        </template>

        <!-- user menu (Profile) rendered for any logged-in user -->
        <template v-if="currentUser">
            <template v-for="(item, i) in userMenu" :key="item">
                <app-menu-item v-if="!item.separator" :item="item" :index="i"></app-menu-item>
            </template>
        </template>
    </ul>
</template>

<style lang="scss" scoped></style>
