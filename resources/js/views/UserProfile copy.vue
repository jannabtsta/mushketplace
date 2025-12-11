<script setup>
import FloatingConfigurator from '@/components/FloatingConfigurator.vue';
import { ref, onMounted, watch, computed } from 'vue';

import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
//import Checkbox from 'primevue/checkbox';
import Toast from 'primevue/toast';
import FileUpload from 'primevue/fileupload';
import Button from 'primevue/button';

import request from '@/utils/request';
import { useAuthStore } from '@/stores/useAuthStore.js';
import { useRouter } from 'vue-router';
//import ChangePassword from '@/components/ChangePassword.vue';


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
    { label: 'Rider', value: 'rider' },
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

async function onPasswordChanged() {
    // Called when child emits 'password-changed'
    // Clear local flags/credentials and reload or redirect
    try {
        localStorage.removeItem('force_password_change');
        localStorage.removeItem('token');
        localStorage.removeItem('user');
    } catch (e) {}

    try {
        // If you have an authStore logout method
        if (authStore && typeof authStore.logout === 'function') {
            authStore.logout();
        } else {
            // Remove default header if using axios
            if (request && request.defaults && request.defaults.headers) {
                delete request.defaults.headers.common['Authorization'];
            }
        }
    } catch (e) {}

    // Redirect to login so user signs in with new password
    router.push({ name: 'login' });
}

// REUSE: Province/City/Barangay from Registration.vue
const PROVINCES = [
  { label: 'Laguna', value: 'Laguna' },
  { label: 'Batangas', value: 'Batangas' }
];
const CITIES_BY_PROVINCE = {
  Laguna: [
    { label: 'San Pedro', value: 'San Pedro' },
    { label: 'Binan', value: 'Binan' },
    { label: 'Sta Rosa', value: 'Sta Rosa' },
    { label: 'Cabuyao', value: 'Cabuyao' },
    { label: 'Calamba', value: 'Calamba' },
  ],
  Batangas: [
    { label: 'Sto Tomas', value: 'Sto Tomas' },
    { label: 'Balete', value: 'Balete' },
    { label: 'Mataas na kahoy', value: 'Mataas na kahoy' },
    { label: 'Lipa', value: 'Lipa' },
  ],
};
const BARANGAYS_BY_CITY = {
  // Laguna
  'San Pedro': [
    'Bagong Silang','Calendola','Chrysanthemum','Cuyab','Estrella','Fatima','G.S.I.S.','Landayan','Langgam','Laram','Magsaysay','Maharlika','Narra','Nueva','Pacita I','Pacita II','Población','Riverside','Rosario','San Antonio','San Lorenzo','San Roque','San Vicente','Sampaguita Village','Santo Niño','United Bayanihan','United Better Living'
  ].map(b => ({ label: b, value: b })),
  'Binan': [
    'Biñan','Bungahan','Canlalay','Casile','De La Paz','Ganado','Langkiwa','Loma','Malaban','Malamig','Mampalasan','Platero','Poblacion','San Antonio','San Francisco Halang ','San Jose','San Vicente','Santo Domingo','Santo Niño','Soro-soro','Santo Tomas','Timbao','Tubigan','Zapote'
  ].map(b => ({ label: b, value: b })),
  'Sta Rosa': [
    'Aplaya','Balibago','Caingin','Dila','Dita','Don Jose','Ibaba','Kanluran (Poblacion Uno)','Labas','Macabling','Malitlit','Malusak (Poblacion Dos)','Market Area (Poblacion Tres)','Pooc','Pulong Santa Cruz','Santo Domingo','Sinalhan','Tagapo'
  ].map(b => ({ label: b, value: b })),
  'Cabuyao': [
    'Baclaran','Banaybanay','Banlic','Bigaa','Butong','Casile','Diezmo','Gulod','Mamatid','Marinig','Niugan','Pittland','Pulo','Sala','San Isidro','Barangay Uno (Pob.)','Barangay Dos (Pob.)','Barangay Tres (Pob.)'
  ].map(b => ({ label: b, value: b })),
  'Calamba': [
    'Bagong Kalsada','Bañadero','Banlic','Barandal','Batino','Bubuyan','Bucal','Bunggo','Burol','Camaligan','Canlubang','Halang','Hornalan','La Mesa','Laguerta','Lawa','Lecheria','Looc','Majada Labas','Makiling','Mapagong','Masili','Mayapa','Milagrosa','Paciano Rizal','Palingon and Lingga, Aplaya','Palo-Alto','Pansol','Parian','Poblacion','Prinza','Punta','Sampiruhan','San Cristobal','Turbina','Ulango','Uwisan'
  ].map(b => ({ label: b, value: b })),

  // Batangas
  'Sto Tomas': [
    'Poblacion I (Barangay I)','Poblacion II (Barangay II)','Poblacion III (Barangay III)','Poblacion IV (Barangay IV)',
    'San Agustin','San Antonio','San Bartolome','San Felix','San Fernando','San Francisco','San Isidro Norte','San Isidro Sur','San Joaquin','San Jose','San Juan','San Luis','San Miguel','San Pablo','San Pedro','San Rafael','San Roque','San Vicente',
    'Santa Ana','Santa Anastacia','Santa Clara','Santa Cruz','Santa Elena','Santa Maria','Santiago','Santa Teresita'
  ].map(b => ({ label: b, value: b })),
  'Balete': [
    'Alangilan','Calawit','Looc','Magapi','Makina','Malabanan','Paligawan','Palsara','Poblacion','Sala','Sampalocan','Solis','San Sebastian'
  ].map(b => ({ label: b, value: b })),
  'Mataas na kahoy': [
    'Barangay I (Pob.)','Barangay II (Pob.)','Barangay III (Pob.)','Barangay IV (Pob.)','Bayorbor','Bubuyan','Calingatan','Kinalaglagan'
  ].map(b => ({ label: b, value: b })),
  'Lipa': [
    'Adya','Anilao','Anilao-Labac','Antipolo del Norte','Antipolo del Sur','Bagong Pook','Balintawak','Banaybanay','Barangay 12','Bolbok','Bugtong na Pulo','Bulacnin','Bulaklakan','Calamias','Cumba','Dagatan','Duhatan','Halang','Inosloban','Kayumanggi','Latag','Lodlod','Lumbang','Mabini','Malagonlong','Malitlit','Marauoy','Mataas na Lupa','Munting Pulo','Pagolingin Bata','Pagolingin East','Pagolingin West','Pangao','Pinagkawitan','Pinagtongulan','Plaridel','Poblacion Barangay 1','Poblacion Barangay 10','Poblacion Barangay 11','Poblacion Barangay 2','Poblacion Barangay 3','Poblacion Barangay 4','Poblacion Barangay 5','Poblacion Barangay 6','Poblacion Barangay 7','Poblacion Barangay 8','Poblacion Barangay 9','Poblacion Barangay 9-A','Pusil','Quezon','Rizal','Sabang','Sampaguita','San Benito','San Carlos','San Celestino','San Francisco','San Guillermo','San Jose','San Lucas','San Salvador','San Sebastian','Santo Niño','Santo Toribio','Sapac','Sico','Talisay','Tambo','Tangob','Tanguay','Tibig','Tipacan'
  ].map(b => ({ label: b, value: b })),
};

// Dependent options + resets
const cityOptions = computed(() => CITIES_BY_PROVINCE[municipality.value ? province.value : province.value] || []);
const barangayOptions = computed(() => BARANGAYS_BY_CITY[municipality.value] || []);
watch(province, () => { municipality.value = ''; barangay.value = ''; });
watch(municipality, () => { barangay.value = ''; });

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

                        <!-- CHANGED: Province/City/Barangay dropdowns -->
                        <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Province</label>
                        <Select v-model="province" :options="PROVINCES" optionLabel="label" optionValue="value" placeholder="Select Province" class="w-full md:w-[30rem] mb-4" />

                        <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Municipality</label>
                        <Select v-model="municipality" :options="cityOptions" optionLabel="label" optionValue="value" :disabled="!province" placeholder="Select Municipality/City" class="w-full md:w-[30rem] mb-4" />

                        <label class="block text-surface-900 dark:text-surface-0 text-xl font-medium mb-2">Barangay</label>
                        <Select v-model="barangay" :options="barangayOptions" optionLabel="label" optionValue="value" :disabled="!municipality" placeholder="Select Barangay" class="w-full md:w-[30rem] mb-4" />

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
