
import { initializeApp } from "firebase/app";
import { getAuth } from "firebase/auth";

const firebaseConfig = {
  apiKey: "AIzaSyAxJCJOAZsA5aEILiMK_0rshSz342iIkCU",
  authDomain: "mushketplace.firebaseapp.com",
  projectId: "mushketplace",
  storageBucket: "mushketplace.firebasestorage.app",
  messagingSenderId: "777003086107",
  appId: "1:777003086107:web:40cd1228183ca3afaf23be",
  measurementId: "G-0SME4SG5CC"
};

const app = initializeApp(firebaseConfig);
export const auth = getAuth(app);
