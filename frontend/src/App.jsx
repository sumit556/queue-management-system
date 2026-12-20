import { BrowserRouter, Link, Route, Routes } from 'react-router-dom';
import ProtectedRoute from './components/ProtectedRoute';
import CustomerPage from './pages/CustomerPage';
import StaffDashboardPage from './pages/StaffDashboardPage';
import StaffLoginPage from './pages/StaffLoginPage';

export default function App() {
  return (
    <BrowserRouter>
      <nav style={{ padding: '10px', display: 'flex', gap: '12px' }}>
        <Link to="/">Customer</Link>
        <Link to="/staff">Staff</Link>
      </nav>

      <Routes>
        <Route path="/" element={<CustomerPage />} />
        <Route path="/staff/login" element={<StaffLoginPage />} />
        <Route
         path="/staff"
         element={
         <ProtectedRoute>
         <StaffDashboardPage />
         </ProtectedRoute>
         }
         />
      </Routes>
    </BrowserRouter>
  );
}