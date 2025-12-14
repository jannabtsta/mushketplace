<template>
  <div class="p-6">
    <h1 class="text-2xl font-bold mb-4">Manage People</h1>

    <div class="flex gap-2 mb-4">
      <button @click="tab = 'users'" :class="tab === 'users' ? activeClass : inactiveClass">Users</button>
      <button @click="tab = 'consumers'" :class="tab === 'consumers' ? activeClass : inactiveClass">Consumers</button>
      <button @click="tab = 'riders'" :class="tab === 'riders' ? activeClass : inactiveClass">Riders</button>
      <button @click="tab = 'farmers'" :class="tab === 'farmers' ? activeClass : inactiveClass">Farmers</button>
    </div>

    <div v-if="loading" class="text-center py-8">Loading...</div>

    <div v-else>
      <!-- USERS TAB -->
      <table v-if="tab === 'users'" class="w-full table-auto">
        <thead>
          <tr>
            <th class="p-2 text-left">ID</th>
            <th class="p-2 text-left">Name</th>
            <th class="p-2 text-left">Email</th>
            <th class="p-2 text-left">Role</th>
            <th class="p-2 text-left">Contact</th>
            <th class="p-2 text-left">Created</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="u in data.users" :key="u.id" class="border-t">
            <td class="p-2">{{ u.id }}</td>
            <td class="p-2">{{ u.name }}</td>
            <td class="p-2">{{ u.email }}</td>
            <td class="p-2">{{ u.role }}</td>
            <td class="p-2">{{ u.contact_no || '-' }}</td>
            <td class="p-2">{{ u.created_at ? new Date(u.created_at).toLocaleString() : '-' }}</td>
          </tr>
        </tbody>
      </table>

      <!-- CONSUMERS TAB -->
      <table v-if="tab === 'consumers'" class="w-full table-auto">
        <thead>
          <tr>
            <th class="p-2 text-left">Consumer ID</th>
            <th class="p-2 text-left">User</th>
            <th class="p-2 text-left">Email</th>
            <th class="p-2 text-left">Delivery Address</th>
            <th class="p-2 text-left">Created</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="c in data.consumers" :key="c.consumer_id">
            <td class="p-2">{{ c.consumer_id }}</td>
            <td class="p-2">{{ c.user_name || '-' }}</td>
            <td class="p-2">{{ c.user_email || '-' }}</td>
            <td class="p-2">{{ c.delivery_address || '-' }}</td>
            <td class="p-2">{{ c.created_at ? new Date(c.created_at).toLocaleString() : '-' }}</td>
          </tr>
        </tbody>
      </table>

      <!-- RIDERS TAB -->
      <table v-if="tab === 'riders'" class="w-full table-auto">
        <thead>
          <tr>
            <th class="p-2 text-left">Rider ID</th>
            <th class="p-2 text-left">User</th>
            <th class="p-2 text-left">Email</th>
            <th class="p-2 text-left">Vehicle</th>
            <th class="p-2 text-left">Status</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in data.riders" :key="r.rider_id">
            <td class="p-2">{{ r.rider_id }}</td>
            <td class="p-2">{{ r.user_name || '-' }}</td>
            <td class="p-2">{{ r.user_email || '-' }}</td>
            <td class="p-2">{{ (r.vehicle_type || '-') + (r.vehicle_model ? ' ' + r.vehicle_model : '') }}</td>
            <td class="p-2">{{ r.status }}</td>
          </tr>
        </tbody>
      </table>

      <!-- FARMERS TAB -->
      <table v-if="tab === 'farmers'" class="w-full table-auto">
        <thead>
          <tr>
            <th class="p-2 text-left">ID</th>
            <th class="p-2 text-left">Business Name</th>
            <th class="p-2 text-left">Address</th>
            <th class="p-2 text-left">Contact</th>
            <th class="p-2 text-left">Created</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="f in data.farmers" :key="f.id">
            <td class="p-2">{{ f.id }}</td>
            <td class="p-2">{{ f.business_name || '-' }}</td>
            <td class="p-2">{{ f.business_address || '-' }}</td>
            <td class="p-2">{{ f.business_contact_no || '-' }}</td>
            <td class="p-2">{{ f.created_at ? new Date(f.created_at).toLocaleString() : '-' }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';

const toast = useToast();
const data = ref({ users: [], consumers: [], riders: [], farmers: [] });
const loading = ref(false);
const tab = ref('users');

const activeClass = 'px-3 py-2 bg-blue-600 text-white rounded';
const inactiveClass = 'px-3 py-2 bg-gray-100 text-gray-700 rounded';

const load = async () => {
  try {
    loading.value = true;
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    const res = await axios.get('https://mushroom.on-forge.com/api/admin/people');
    data.value = res.data;
  } catch (e) {
    console.error(e);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to load people data' });
  } finally {
    loading.value = false;
  }
};

onMounted(() => {
  load();
});
</script>

<style scoped>
table { border-collapse: collapse; width: 100%; }
thead th { border-bottom: 1px solid #e5e7eb; padding: 8px; text-align: left; }
tbody td { padding: 8px; border-bottom: 1px solid #f3f4f6; }
</style>
