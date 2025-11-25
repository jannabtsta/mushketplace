<script setup>
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';
import { ref, onMounted, watch } from 'vue';

import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Checkbox from 'primevue/checkbox';
import Toast from 'primevue/toast';
import FileUpload from 'primevue/fileupload';
import Button from 'primevue/button';

import request from '@/utils/request';
import { useAuthStore } from '@/stores/useAuthStore.js';
import { useRouter } from 'vue-router';

const router = useRouter();
const authStore = useAuthStore();

// Fields
const userId = ref(null);
const first_name = ref('');
const middle_name = ref('');
const last_name = ref('');
const email = ref('');
const role = ref(null);
const contact_no = ref('');
const address = ref('');
const barangay = ref('');
const municipality = ref('');
const province = ref('');
const birth_day = ref('');
const business_name = ref('');
const business_address = ref('');
const business_contact_no = ref('');

const checked = ref(false);

const roles = ref([
    { label: 'Farmer', value: 'farmer' },
    { label: 'Consumer', value: 'consumer' },
    { label: 'Admin', value: 'admin' }
]);

// NEW: show prompt/banner if user must change password
const forcePasswordChange = ref(localStorage.getItem('force_password_change') === 'true');

watch(() => localStorage.getItem('force_password_change'), () => {
    forcePasswordChange.value = localStorage.getItem('force_password_change') === 'true';
});

function onAdvancedUpload(event) {
    console.log('Upload event:', event);
}

async function loadUser() {
    try {
        // Try to fetch authenticated user from API
        const { data } = await request.get('/user');

        // Response shape may vary (raw user object or wrapped). Normalize.
        let u = data;
        if (data?.data) u = data.data;
        if (data?.message) u = data.message;
        if (u?.user) u = u.user;

        if (!u || !u.id) {
            // Not authenticated - redirect to login
            router.push({ name: 'login' });
            return;
        }

        userId.value = u.id;
        first_name.value = u.first_name || '';
        middle_name.value = u.middle_name || '';
        last_name.value = u.last_name || '';
        email.value = u.email || '';
        role.value = u.role || '';
        contact_no.value = u.contact_no || u.contact_number || '';
        address.value = u.address || '';
        barangay.value = u.barangay || '';
        municipality.value = u.municipality || '';
        province.value = u.province || '';
        birth_day.value = u.birth_day || '';
        business_name.value = u.business_name || '';
        business_address.value = u.business_address || '';
        business_contact_no.value = u.business_contact_no || '';

        // Update authStore and localStorage to ensure latest data
        try {
            authStore.set_user(u);
            localStorage.setItem('user', JSON.stringify(u));
        } catch (e) {
            // ignore
        }
    } catch (e) {
        console.error('Failed to load user', e);
        router.push({ name: 'login' });
    }
}

async function saveProfile() {
    if (!userId.value) return;

    const payload = {
        role: role.value,
        email: email.value,
        first_name: first_name.value,
        middle_name: middle_name.value,
        last_name: last_name.value,
        contact_no: contact_no.value,
        address: address.value,
        barangay: barangay.value,
        municipality: municipality.value,
        province: province.value,
        birth_day: birth_day.value,
        business_name: business_name.value,
        business_address: business_address.value,
        business_contact_no: business_contact_no.value
    };

    try {
        const url = `api/user/profile/${userId.value}`;
        const resp = await request.put(url, payload);

        // Normalize response; ProfileController returns {message: 'updated'} on success
        // Refresh user from server to get current state
        await loadUser();

        // Notify other components
        window.dispatchEvent(new Event('user-changed'));
        alert('Profile updated successfully');
    } catch (err) {
        console.error('Error updating profile', err);
        alert('Failed to update profile. See console for details.');
    }
}

async function changePassword() {
    try {
        const current_password = document.getElementById('current_password')?.value || '';
        const password = document.getElementById('new_password')?.value || '';
        const password_confirmation = document.getElementById('confirm_password')?.value || '';

        const payload = {
            current_password,
            password,
            password_confirmation
        };

        const resp = await request.post('/user/change-password', payload);
        alert(resp.data.message || 'Password changed');

        // Clear the force-password flag if present and refresh user info (ProfileRepository may have updated admin role)
        try {
            localStorage.removeItem('force_password_change');
            forcePasswordChange.value = false;
        } catch (e) { /* ignore */ }

        // clear fields
        try {
            document.getElementById('current_password').value = '';
            document.getElementById('new_password').value = '';
            document.getElementById('confirm_password').value = '';
        } catch (e) {}

        // reload user to reflect new role or other changes and re-sync
        await loadUser();
    } catch (err) {
        console.error('Error changing password', err);
        if (err?.response?.data?.errors) {
            const first = Object.values(err.response.data.errors)[0][0];
            alert(first || 'Failed to change password');
        } else if (err?.message) {
            alert(err.message || 'Failed to change password');
        } else {
            alert('Failed to change password');
        }
    }
}

onMounted(() => {
    loadUser();
});
</script>

<template>
    <FloatingConfigurator />
    <div class="bg-surface-50 dark:bg-surface-950 flex items-center justify-center min-h-screen min-w-[100vw] overflow-hidden">
      <div class="flex flex-row gap-12 items-start justify-center">
        <!-- FORM Container (Left) -->
        <div class="flex flex-col items-center justify-center">
            <div style="border-radius: 56px; padding: 0.3rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33, 150, 243, 0) 30%)">
                <div class="w-full bg-surface-0 dark:bg-surface-900 py-20 px-8 sm:px-20" style="border-radius: 53px">
                    <div class="text-center mb-8">
                        <h2>🍄</h2>
                        <div class="text-surface-900 dark:text-surface-0 text-3xl font-medium mb-4">Welcome to Mushketplace!</div>
                        <span class="text-muted-color font-medium">Sign in to continue</span>
                    </div>

                    <div>
                        <label for="first_name" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">First Name</label>
                        <InputText id="first_name" type="text" placeholder="First name" class="w-full md:w-[30rem] mb-4" v-model="first_name" />

                        <label for="middle_name" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Middle Name</label>
                        <InputText id="middle_name" type="text" placeholder="Middle name" class="w-full md:w-[30rem] mb-4" v-model="middle_name" />

                        <label for="last_name" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Last Name</label>
                        <InputText id="last_name" type="text" placeholder="Last name" class="w-full md:w-[30rem] mb-4" v-model="last_name" />

                        <label for="email" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Email</label>
                        <InputText id="email" type="text" placeholder="Email" class="w-full md:w-[30rem] mb-4" v-model="email" />

                        <label for="contact_no" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Contact Number</label>
                        <InputText id="contact_no" type="text" placeholder="Contact Number" class="w-full md:w-[30rem] mb-4" v-model="contact_no" />

                        <label for="address" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Address</label>
                        <InputText id="address" type="text" placeholder="Address" class="w-full md:w-[30rem] mb-4" v-model="address" />

                        <label for="barangay" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Barangay</label>
                        <InputText id="barangay" type="text" placeholder="Barangay" class="w-full md:w-[30rem] mb-4" v-model="barangay" />

                        <label for="municipality" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Municipality</label>
                        <InputText id="municipality" type="text" placeholder="Municipality" class="w-full md:w-[30rem] mb-4" v-model="municipality" />

                        <label for="province" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Province</label>
                        <InputText id="province" type="text" placeholder="Province" class="w-full md:w-[30rem] mb-4" v-model="province" />

                        <label for="birth_day" class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Birth Day</label>
                        <InputText id="birth_day" type="date" class="w-full md:w-[30rem] mb-4" v-model="birth_day" />

                        <div class="card flex justify-center mb-4">
                            <Select v-model="role" :options="roles" optionLabel="label" optionValue="value" placeholder="Select Account Type" class="w-full md:w-56" />
                        </div>

                        <div class="flex gap-4 mt-6">
                            <Button label="Save Profile" class="p-button-success" @click="saveProfile" />
                            <Button label="Cancel" class="p-button-secondary" @click="$router.push({ name: 'dashboard' })" />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- UPLOAD Container (Right) -->
        <div class="flex flex-col items-center justify-center">
            <div style="border-radius: 56px; padding: 0.3rem; background: linear-gradient(180deg, var(--primary-color) 10%, rgba(33, 150, 243, 0) 30%)">
                <div class="w-full bg-surface-0 dark:bg-surface-900 py-20 px-8 sm:px-20" style="border-radius: 53px">
                    <h3 class="text-lg font-semibold mb-4 text-surface-900 dark:text-surface-0 whitespace-pre-line">Upload Valid Government ID</h3>
                    <div class="card mb-6 w-full max-w-sm">
                        <Toast />
                        <FileUpload name="gov_id" url="/api/upload" @upload="onAdvancedUpload" :multiple="true" accept="image/*" :maxFileSize="1000000" auto>
                            <template #empty>
                                <span>Drag and drop files here or click to upload.</span>
                            </template>
                        </FileUpload>
                    </div>

                    <h3 class="text-lg font-semibold mb-4 text-surface-900 dark:text-surface-0 whitespace-pre-line">Upload a selfie with Valid ID and your Farm at your background</h3>
                    <div class="card mb-6 w-full max-w-sm">
                        <Toast />
                        <FileUpload name="selfie_farm" url="/api/upload" @upload="onAdvancedUpload" :multiple="true" accept="image/*" :maxFileSize="1000000" auto>
                            <template #empty>
                                <span>Drag and drop files here or click to upload.</span>
                            </template>
                        </FileUpload>
                    </div>

                    <h3 class="text-lg font-semibold mb-4 text-surface-900 dark:text-surface-0 whitespace-pre-line">Image of your Farm and harvested oyster mushroom</h3>
                    <div class="card w-full max-w-sm">
                        <Toast />
                        <FileUpload name="farm_harvest" url="/api/upload" @upload="onAdvancedUpload" :multiple="true" accept="image/*" :maxFileSize="1000000" auto>
                            <template #empty>
                                <span>Drag and drop files here or click to upload.</span>
                            </template>
                        </FileUpload>
                    </div>
                    
                    <!-- Add/improve banner when user must update password (admin_temp) -->
                    <div v-if="forcePasswordChange" class="fixed top-16 right-6 z-50 p-4 bg-yellow-100 border border-yellow-300 rounded shadow">
                      <div class="text-sm font-semibold">Password reset required</div>
                      <div class="text-xs text-gray-700 mt-1">You are using a temporary password sent via email. Please update your password in the Change Password section below.</div>
                      <div class="mt-2 flex gap-2">
                        <button class="px-2 py-1 bg-yellow-600 text-white rounded" @click="$router.push({ name: 'userprofile' })">Open Profile</button>
                        <button class="px-2 py-1 bg-gray-200 rounded" @click="localStorage.removeItem('force_password_change'); forcePasswordChange = false">Dismiss</button>
                      </div>
                    </div>

                    <h3 v-if="forcePasswordChange" class="text-lg font-semibold mb-4 text-surface-900 dark:text-surface-0 whitespace-pre-line">Add Password</h3>
                    <h3 v-else class="text-lg font-semibold mb-4 text-surface-900 dark:text-surface-0 whitespace-pre-line">Change Password</h3>
                    <div class="card mb-6 w-full max-w-sm">
                        <label class="block mb-2">Current Password</label>
                        <InputText id="current_password" type="password" class="w-full mb-3" />
                        <label class="block mb-2">New Password</label>
                        <InputText id="new_password" type="password" class="w-full mb-3" />
                        <label class="block mb-2">Confirm New Password</label>
                        <InputText id="confirm_password" type="password" class="w-full mb-3" />
                        <div class="flex justify-end">
                            <Button label="Change Password" class="p-button-warning" @click="changePassword" />
                        </div>
                    </div>
                </div>
            </div>
        </div>
      </div>
    </div>
</template>

<style scoped>
.pi-eye {
    transform: scale(1.6);
    margin-right: 1rem;
}

.pi-eye-slash {
    transform: scale(1.6);
    margin-right: 1rem;
}
</style>
