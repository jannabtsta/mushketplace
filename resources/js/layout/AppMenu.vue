<script setup>
import { ref, onMounted, onUnmounted } from 'vue';

import AppMenuItem from './AppMenuItem.vue';

//SIDE BAR

/*const model = ref([
    {
        label: 'Home',
        items: [{ label: 'Dashboard', icon: 'pi pi-fw pi-home', to: '/' }]
    },
    {
        label: 'UI Components',
        items: [
            { label: 'Form Layout', icon: 'pi pi-fw pi-id-card', to: '/uikit/formlayout' },
            { label: 'Input', icon: 'pi pi-fw pi-check-square', to: '/uikit/input' }
        ]
    }
]);*/

// Admin-specific menu (only shown for admin users)
const adminMenu = ref([
    {
        label: 'Admin',
        items: [
            { label: 'Admin Home', icon: 'pi pi-fw pi-cog', to: '/admin/home' },
            { label: 'Add Stock', icon: 'pi pi-fw pi-plus', to: '/admin/addstock' },
            { label: 'Add Farmer', icon: 'pi pi-fw pi-user-plus', to: '/admin/farmer-details/add' },
            { label: 'Add Rider Referral', icon: 'pi pi-fw pi-ticket', to: '/admin/rider-referral' },
            { label: 'Item Masters', icon: 'pi pi-fw pi-folder', to: '/admin/item-masters' }
        ]
    }
]);

const currentUser = ref(null);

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
    window.addEventListener('user-changed', readUser);
});

onUnmounted(() => {
    window.removeEventListener('storage', readUser);
    window.removeEventListener('user-changed', readUser);
});
</script>

<template>
    <ul class="layout-menu">
        <template v-for="(item, i) in model" :key="item">
            <app-menu-item v-if="!item.separator" :item="item" :index="i"></app-menu-item>
            <li v-if="item.separator" class="menu-separator"></li>
        </template>
        <!-- admin menu rendered only when logged in user is admin -->
        <template v-if="currentUser && currentUser.role === 'admin'">
            <template v-for="(item, i) in adminMenu" :key="item">
                <app-menu-item v-if="!item.separator" :item="item" :index="i"></app-menu-item>
            </template>
        </template>
    </ul>
</template>

<style lang="scss" scoped></style>
