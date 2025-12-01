<script setup>
import { useLayout } from '@/layout/composables/layout';
import AppConfigurator from './AppConfigurator.vue';
import axios from 'axios';
import { useRouter } from 'vue-router';
import mushketText from '@/assets/images/mushketText (1).png';
import { ref, computed, onMounted, onUnmounted } from 'vue';

const { toggleMenu, toggleDarkMode, isDarkTheme } = useLayout();
const router = useRouter();

// NEW: Add user state and computed home route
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

const homeRoute = computed(() => {
    if (!currentUser.value) return '/';
    switch (currentUser.value.role) {
        case 'admin':
        case 'superadmin':
            return '/admin/home';
        case 'consumer':
            return '/consumer/preorder';
        case 'rider':
            return '/rider/active-orders';
        default:
            return '/';
    }
});

// Logout: call backend, clear auth state, and notify other components
async function logout() {
    try {
        await axios.get('api/logout');
    } catch (e) {
        // ignore server errors
    }

    localStorage.removeItem('token');
    localStorage.removeItem('user');
    if (axios.defaults.headers.common['Authorization']) {
        delete axios.defaults.headers.common['Authorization'];
    }

    try {
        window.dispatchEvent(new Event('user-changed'));
    } catch (e) {}

    router.push({ name: 'login' });
}

// Open profile page: ensure Authorization header and navigate to profile
function openProfile() {
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    router.push({ name: 'userprofile' });
}
</script>

<template>
    <div class="layout-topbar layout-topbar bg-gradient-to-r from-orange-600 via-orange-500 to-orange-400 shadow-lg">
        <div class="layout-topbar-logo-container">
            <button class="layout-menu-button layout-topbar-action" @click="toggleMenu">
                <i class="pi pi-bars"></i>
            </button>
            <router-link :to="homeRoute" class="layout-topbar-logo">
                <!-- ENLARGED: much bigger on all breakpoints -->
                <img
                  :src="mushketText"
                  alt="Mushketplace"
                  class="h-65 md:h-45 lg:h-48 w-auto"
                  style="object-fit: contain;"
                />
            </router-link>
        </div>

        <div class="layout-topbar-actions">
            <div class="layout-config-menu">
                <button type="button" class="layout-topbar-action" @click="toggleDarkMode">
                    <i :class="['pi', { 'pi-moon': isDarkTheme, 'pi-sun': !isDarkTheme }]" ></i>
                </button>
                <div class="relative">
                    <button
                        v-styleclass="{ selector: '@next', enterFromClass: 'hidden', enterActiveClass: 'animate-scalein', leaveToClass: 'hidden', leaveActiveClass: 'animate-fadeout', hideOnOutsideClick: true }"
                        type="button"
                        class="layout-topbar-action layout-topbar-action-highlight"
                    >
                        <i class="pi pi-palette"></i>
                    </button>
                    <AppConfigurator />
                </div>
            </div>

            <button
                class="layout-topbar-menu-button layout-topbar-action"
                v-styleclass="{ selector: '@next', enterFromClass: 'hidden', enterActiveClass: 'animate-scalein', leaveToClass: 'hidden', leaveActiveClass: 'animate-fadeout', hideOnOutsideClick: true }"
            >
                <i class="pi pi-ellipsis-v"></i>
            </button>

            <div class="layout-topbar-menu hidden lg:block">
                <div class="layout-topbar-menu-content">
                    <button type="button" class="layout-topbar-action">
                        <i class="pi pi-calendar"></i>
                        <span>Calendar</span>
                    </button>
                    <button type="button" class="layout-topbar-action">
                        <i class="pi pi-inbox"></i>
                        <span>Messages</span>
                    </button>
                    <button type="button" class="layout-topbar-action" @click="openProfile">
                        <i class="pi pi-user"></i>
                        <span>Profile</span>
                    </button>
                    <button type="button" class="layout-topbar-action" @click="logout">
                        <i class="pi pi-sign-out"></i>
                        <span>Logout</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
