import { CrmWorkspaceComponent } from './features/crm/workspace.component';
import { Routes } from '@angular/router';
import { authGuard } from './core/auth/auth.guard';
import { platformGuard } from './core/auth/platform.guard';
import { LoginComponent } from './features/auth/login.component';
import { PlatformLoginComponent } from './features/platform/platform-login.component';
import { PlatformTenantsComponent } from './features/platform/platform-tenants.component';
import { ShellComponent } from './layout/shell.component';
import { DashboardComponent } from './features/dashboard/dashboard.component';
import { BranchesComponent } from './features/branches/branches.component';
import { UsersComponent } from './features/users/users.component';
import { RolesComponent } from './features/roles/roles.component';
import { ModulesComponent } from './features/modules/modules.component';
import { OrganizationComponent } from './features/organization/organization.component';
import { SettingsComponent } from './features/settings/settings.component';
import { AuditComponent } from './features/audit/audit.component';
import { PlatformPlansComponent } from './features/platform/platform-plans.component';
import { CustomersComponent } from './features/crm/customers.component';
import { CustomerDetailComponent } from './features/crm/customer-detail.component';
import { LeadsComponent } from './features/crm/leads.component';
export const routes: Routes = [
  { path: 'platform/login', component: PlatformLoginComponent },
  {
    path: 'platform/tenants',
    component: PlatformTenantsComponent,
    canActivate: [platformGuard],
  },
  {
    path: 'platform/plans',
    component: PlatformPlansComponent,
    canActivate: [platformGuard],
  },
  { path: 'login', component: LoginComponent },
  {
    path: '',
    component: ShellComponent,
    canActivate: [authGuard],
    children: [
      { path: 'setup', loadComponent: () => import('./features/onboarding/onboarding.component').then(m => m.OnboardingComponent) },
      { path: 'finance', loadComponent: () => import('./features/finance/finance.component').then(m => m.FinanceComponent) },
      { path: 'inventory', loadComponent: () => import('./features/inventory/inventory.component').then(m => m.InventoryComponent) },
      { path: 'sales', loadComponent: () => import('./features/sales/sales.component').then(m => m.SalesComponent) },
      {
        path: 'crm/opportunities',
        component: CrmWorkspaceComponent,
        data: { mode: 'opportunities' },
      },
      {
        path: 'crm/tickets',
        component: CrmWorkspaceComponent,
        data: { mode: 'tickets' },
      },
      {
        path: 'crm/reports',
        component: CrmWorkspaceComponent,
        data: { mode: 'reports' },
      },
      { path: 'dashboard', component: DashboardComponent },
      { path: 'organization', component: OrganizationComponent },
      { path: 'branches', component: BranchesComponent },
      { path: 'users', component: UsersComponent },
      { path: 'roles', component: RolesComponent },
      { path: 'modules', component: ModulesComponent },
      { path: 'settings', component: SettingsComponent },
      { path: 'audit', component: AuditComponent },
      {
        path: 'catalog',
        component: CatalogComponent,
      },
      { path: 'crm/customers', component: CustomersComponent },
      { path: 'crm/customers/:id', component: CustomerDetailComponent },
      { path: 'crm/leads', component: LeadsComponent },
      { path: '', pathMatch: 'full', redirectTo: 'dashboard' },
    ],
  },
  { path: '**', redirectTo: '' },
];
import { CatalogComponent } from './features/catalog/catalog.component';
