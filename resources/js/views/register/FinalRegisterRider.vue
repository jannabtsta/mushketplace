<template>
  <div class="registration-container">
    <h2>Rider Registration</h2>

    <form @submit.prevent="submitRider">
      <div>
        <label>Vehicle Type:</label>
        <input type="text" v-model="form.vehicle_type" required />
      </div>

      <div>
        <label>Vehicle Model:</label>
        <input type="text" v-model="form.vehicle_model" required />
      </div>

      <div>
        <label>Vehicle Color:</label>
        <input type="text" v-model="form.vehicle_color" required />
      </div>

      <div>
        <label>License Number:</label>
        <input type="text" v-model="form.license_no" required />
      </div>

      <div>
        <label>Referral Code (optional):</label>
        <input type="text" v-model="form.ref_code" />
      </div>

      <button type="submit">Register as Rider</button>
    </form>

    <div v-if="errors.length" class="error-container">
     
      <ul>
        <li v-for="(err, index) in errors" :key="index">{{ err }}</li>
      </ul>
    </div>

    <div v-if="successMessage" class="success-message">
      <p>{{ successMessage }}</p>
    </div>
  </div>
</template>

<script>
import axios from "axios";
import { ref } from "vue";
import { useRouter } from "vue-router";

export default {
  setup() {
    const router = useRouter();
    const form = ref({
      vehicle_type: "",
      vehicle_model: "",
      vehicle_color: "",
      license_no: "",
      ref_code: "",
    });

    const errors = ref([]);
    const successMessage = ref("");

    const submitRider = async () => {
      console.log("🚀 Submitting rider form:", form.value);
      errors.value = [];
      successMessage.value = "";

      try {
        const token = localStorage.getItem("token");

        const response = await axios.post(
          "http://127.0.0.1:8000/api/final-register-rider",
          form.value,
          {
            headers: {
              Authorization: `Bearer ${token}`,
            },
          }
        );

        console.log("✅ Rider registered:", response.data);
        successMessage.value = response.data.message;

        // ✅ Redirect to rider dashboard after success
        setTimeout(() => {
          router.push({ name: "rider-dashboard" });
        }, 1200);

      } catch (err) {
        console.error("❌ Error submitting rider registration:", err.response?.data || err);
        if (err.response?.status === 401) {
          errors.value = ["You are not authenticated. Please register again."];
        } else if (err.response?.status === 422) {
          errors.value = Object.values(err.response.data.errors).flat();
        } else {
          errors.value = [err.response?.data?.message || "An error occurred."];
        }
      }
    };

    return { form, errors, successMessage, submitRider };
  },
};
</script>

<style scoped>
.registration-container {
  max-width: 400px;
  margin: 2rem auto;
  padding: 1rem;
  border: 1px solid #ccc;
  border-radius: 8px;
}
form div {
  margin-bottom: 0.5rem;
}
button {
  padding: 0.5rem 1rem;
  cursor: pointer;
}
.error-container {
  color: red;
  margin-top: 1rem;
}
.success-message {
  color: green;
  margin-top: 1rem;
}
</style>
