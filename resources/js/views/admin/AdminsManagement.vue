<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import Dialog from 'primevue/dialog';
import ProgressSpinner from 'primevue/progressspinner';

const toast = useToast();

const admins = ref([]);
const email = ref('');
const name = ref('');
const loading = ref(false);
const listLoading = ref(false);

// Ensure axios Authorization header is set from token stored at login
const token = localStorage.getItem('token');
if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
else delete axios.defaults.headers.common['Authorization'];

const loadAdmins = async () => {
  listLoading.value = true;
  try {
    const res = await axios.get('https://mushroom.on-forge.com/api/admins');
    admins.value = (res.data || []);
  } catch (err) {
    console.error(err);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load admins' });
  } finally {
    listLoading.value = false;
  }
};

onMounted(() => {
  loadAdmins();
});

const invite = async () => {
  try {
    loading.value = true;
    const payload = {
      email: email.value,
      name: name.value
    };
    const res = await axios.post('https://mushroom.on-forge.com/api/admins/invite', payload);
    toast.add({ severity: 'success', summary: 'Invited', detail: res.data.message });
    email.value = '';
    name.value = '';
    await loadAdmins();
  } catch (err) {
    console.error(err);
    toast.add({ severity: 'error', summary: 'Error', detail: err.response?.data?.message || 'Failed to invite admin' });
  } finally {
    loading.value = false;
  }
};

// Permission management removed; updatePermissions disabled
</script>

<template>
  <div class="p-6 max-w-3xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold text-gray-800 mb-6">Admin Management (Superadmin)</h2>

    <div class="mb-6">
      <h3 class="font-semibold">Invite Admin</h3>
      <div class="grid gap-2 mt-2">
        <input v-model="email" placeholder="Email" class="p-2 border rounded" />
        <input v-model="name" placeholder="Name (optional)" class="p-2 border rounded" />
        <div class="flex gap-4 items-center">
          <small class="text-gray-600">Access management is disabled. Invited admins will have default admin access.</small>
        </div>
        <button @click="invite" :disabled="loading" class="bg-blue-600 text-white px-4 py-2 rounded">{{ loading ? 'Inviting...' : 'Invite' }}</button>
      </div>
    </div>

    <div>
      <h3 class="font-semibold">Existing Admins</h3>
      <table class="w-full mt-3 border-collapse">
        <thead>
          <tr class="text-left">
            <th class="p-2">Username</th>
            <th class="p-2">Role Level</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="a in admins" :key="a.admin_id" class="border-t">
            <td class="p-2">{{ a.username }}</td>
            <td class="p-2">{{ a.role_level }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <Dialog :visible="loading || listLoading" modal :closable="false" header="Processing">
    <div class="flex justify-center p-6">
      <ProgressSpinner strokeWidth="4" style="width:48px;height:48px" />
    </div>
  </Dialog>
</template>
