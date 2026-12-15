// Module1/js/dashboard.js
document.addEventListener('DOMContentLoaded', () => {
    const userNameEl = document.getElementById('userName');
    const userRoleEl = document.getElementById('userRole');
    const userAvatarEl = document.getElementById('userAvatar');
    const userDropdown = document.getElementById('userDropdown');
    const pageTitleEl = document.getElementById('pageTitle');
    const privilegeListEl = document.getElementById('privilegeList');
    const roleNavLinksEl = document.getElementById('roleNavLinks');
    const logoutBtn = document.getElementById('logoutBtn');
    const helpFab = document.getElementById('helpFab');
    const helpTooltip = document.getElementById('helpTooltip');

    // SVG Icons for Sidebar Items
    const icons = {
        users: `<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>`,
        verify: `<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><polyline points="17 11 19 13 23 9"></polyline></svg>`,
        staff: `<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle><path d="M12 14l2 2 4-4"></path></svg>`,
        equipment: `<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>`,
        penalty: `<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>`,
        issuePenalty: `<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>`,
        report: `<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>`,
        docs: `<svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>`
    };

    // Role-based privileges & grouped sidebar links
    const roleConfig = {
        'Student': {
            title: 'Student Dashboard',
            privileges: [
                'Manage personal profile, academic program & emergency contacts',
                'Upload Student ID & course enrollment verification',
                'Book lab spaces (Module 2) & borrow hardware (Module 3)'
            ],
            sections: [
                {
                    group: 'Verification',
                    items: [
                        { label: 'Student Documents', href: 'student_documents.php', icon: icons.docs }
                    ]
                }
            ]
        },
        'Lab Technical Staff': {
            title: 'Lab Technical Staff Dashboard',
            privileges: [
                'Register new lab equipment & approve pending equipment',
                'Generate & scan unique equipment QR code tags',
                'Manage hardware check-out/return (Module 3) & penalties (Module 4)'
            ],
            sections: [
                {
                    group: 'Equipment',
                    items: [
                        { label: 'Equipment Records', href: 'equipment.php', icon: icons.equipment, badgeKey: 'pending_equipment' }
                    ]
                },
                {
                    group: 'Penalty Management',
                    items: [
                        { label: 'Penalty Dashboard', href: '../ManagePenalty/penaltydboard.html', icon: icons.report },
                        { label: 'Penalty List', href: '../ManagePenalty/penaltylist.html', icon: icons.penalty },
                        { label: 'Issue Penalty', href: '../ManagePenalty/penaltyissue.html', icon: icons.issuePenalty }
                    ]
                }
            ]
        },
        'System Administrator': {
            title: 'System Administrator Dashboard',
            privileges: [
                'Verify & approve/reject newly registered student accounts',
                'Create Lab Technical Staff & Lab Administrator accounts',
                'Full CRUD management over users, equipment & penalty records'
            ],
            sections: [
                {
                    group: 'User Management',
                    items: [
                        { label: 'Manage Users', href: 'user_management.php', icon: icons.users },
                        { label: 'Student Registration', href: 'user_management.php?tab=Pending', icon: icons.verify, badgeKey: 'pending_students' },
                        { label: 'Student Verification', href: 'document_verification.php', icon: icons.docs },
                        { label: 'Staff Accounts', href: 'user_management.php?role=staff', icon: icons.staff }
                    ]
                },
                {
                    group: 'Equipment',
                    items: [
                        { label: 'Equipment Records', href: 'equipment.php', icon: icons.equipment, badgeKey: 'pending_equipment' }
                    ]
                },
                {
                    group: 'Penalty Management',
                    items: [
                        { label: 'Penalty Dashboard', href: '../ManagePenalty/penaltydboard.html', icon: icons.report },
                        { label: 'Penalty List', href: '../ManagePenalty/penaltylist.html', icon: icons.penalty },
                        { label: 'Issue Penalty', href: '../ManagePenalty/penaltyissue.html', icon: icons.issuePenalty }
                    ]
                }
            ]
        },
        'Lab Administrator': {
            title: 'Lab Administrator Dashboard',
            privileges: [
                'Manage lab venues, workstations & temporary closures (Module 2)',
                'View lab reservation analytics & user profile'
            ],
            sections: [
                {
                    group: 'Penalty Management',
                    items: [
                        { label: 'Penalty Dashboard', href: '../ManagePenalty/penaltydboard.html', icon: icons.report },
                        { label: 'Penalty List', href: '../ManagePenalty/penaltylist.html', icon: icons.penalty }
                    ]
                }
            ]
        }
    };

    // Generate 2-letter initials for top-right avatar
    function getInitials(fullName) {
        if (!fullName) return 'FK';
        const cleaned = fullName.replace(/\(.*?\)/g, '').trim();
        const parts = cleaned.split(/\s+/);
        if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }

    // Fetch dashboard data & session info from dashboard.php?ajax=1
    fetch('dashboard.php?ajax=1', {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'unauthenticated') {
                window.location.href = data.redirect;
                return;
            }

            if (data.status !== 'success') {
                alert(data.message || 'Unable to load dashboard.');
                return;
            }

            // Redirect Students to their dedicated dashboard file
            if (data.user.role_name === 'Student') {
                window.location.href = 'student_dashboard.php';
                return;
            }

            // 1. Set User Name, Role & Avatar Initials
            const { name, role_name } = data.user;
            userNameEl.textContent = name;
            userRoleEl.textContent = role_name;
            userAvatarEl.textContent = getInitials(name);

            const config = roleConfig[role_name] || {
                title: 'Dashboard',
                privileges: ['Standard system access'],
                sections: []
            };

            pageTitleEl.textContent = config.title;

            // Render Role Privileges
            privilegeListEl.innerHTML = config.privileges
                .map(item => `<li>${item}</li>`)
                .join('');

            // Render Grouped Role Sidebar Links with Gold Count Badges
            roleNavLinksEl.innerHTML = config.sections.map(sec => {
                const linksHtml = sec.items.map(link => {
                    const count = link.badgeKey ? Number(data.kpis[link.badgeKey] || 0) : 0;
                    const badgeHtml = count > 0 ? `<span class="nav-badge">${count}</span>` : '';
                    return `
                        <a href="${link.href}" class="nav-item">
                            ${link.icon}
                            <span>${link.label}</span>
                            ${badgeHtml}
                        </a>
                    `;
                }).join('');

                return `<div class="nav-group-label">${sec.group}</div>${linksHtml}`;
            }).join('');

            // 2. Populate KPI Cards
            document.getElementById('kpiApprovedUsers').textContent = data.kpis.approved_users;
            document.getElementById('kpiPendingStudents').textContent = data.kpis.pending_students;
            document.getElementById('kpiTotalEquipment').textContent = data.kpis.total_equipment;
            document.getElementById('kpiPendingEquipment').textContent = data.kpis.pending_equipment;

            // 3. Render Charts (Chart.js)
            renderEquipmentChart(data.charts.equipment_by_category);
            renderProgramChart(data.charts.students_by_program);

            // 4. Populate Pending Tables
            renderPendingStudents(data.tables.pending_students);
            renderPendingEquipment(data.tables.pending_equipment);
        })
        .catch(() => {
            alert('Error connecting to server. Please check Apache & MySQL.');
        });

    // Chart 1: Equipment by Category (Bar Chart)
    function renderEquipmentChart(rows) {
        const ctx = document.getElementById('equipmentChart').getContext('2d');
        const labels = rows.length ? rows.map(r => r.category_name) : ['No Categories Yet'];
        const values = rows.length ? rows.map(r => Number(r.total)) : [0];

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Number of Equipment',
                    data: values,
                    backgroundColor: '#0b6e6e',
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, ticks: { stepSize: 1 } }
                }
            }
        });
    }

    // Chart 2: Students by Academic Program (Doughnut Chart)
    function renderProgramChart(rows) {
        const ctx = document.getElementById('programChart').getContext('2d');
        const labels = rows.length ? rows.map(r => r.program_label) : ['No Programs Yet'];
        const values = rows.length ? rows.map(r => Number(r.total)) : [0];

        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: values,
                    backgroundColor: [
                        '#0b6e6e', '#f4c44e', '#14b8a6', '#064e4e',
                        '#eab308', '#2dd4bf', '#64748b'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } }
                }
            }
        });
    }

    // Table 1: Pending Students
    function renderPendingStudents(rows) {
        const tbody = document.getElementById('pendingStudentsBody');
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="4" class="empty-cell">No pending student registrations.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map(r => `
            <tr>
                <td>${escapeHtml(r.name)}</td>
                <td>${escapeHtml(r.matric_number)}</td>
                <td>${escapeHtml(r.program_name)}</td>
                <td><span class="status-pill">${escapeHtml(r.status)}</span></td>
            </tr>
        `).join('');
    }

    // Table 2: Pending Equipment
    function renderPendingEquipment(rows) {
        const tbody = document.getElementById('pendingEquipmentBody');
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="4" class="empty-cell">No pending equipment approvals.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map(r => `
            <tr>
                <td>${escapeHtml(r.equipment_name)}</td>
                <td>${escapeHtml(r.serial_number)}</td>
                <td>${escapeHtml(r.location_label)}</td>
                <td><span class="status-pill">${escapeHtml(r.registration_status)}</span></td>
            </tr>
        `).join('');
    }

    // User avatar dropdown toggle
    if (userAvatarEl && userDropdown) {
        userAvatarEl.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = userDropdown.classList.toggle('show');
            userAvatarEl.setAttribute('aria-expanded', String(isOpen));
        });

        document.addEventListener('click', (e) => {
            if (!userDropdown.contains(e.target) && e.target !== userAvatarEl) {
                userDropdown.classList.remove('show');
                userAvatarEl.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // Floating help (?) tooltip toggle
    helpFab.addEventListener('click', (e) => {
        e.stopPropagation();
        helpTooltip.classList.toggle('show');
    });

    document.addEventListener('click', (e) => {
        if (!helpTooltip.contains(e.target) && e.target !== helpFab) {
            helpTooltip.classList.remove('show');
        }
    });

    // Logout handler
    logoutBtn.addEventListener('click', () => {
        if (!confirm('Are you sure you want to log out of MyFKLab?')) {
            return;
        }

        logoutBtn.disabled = true;
        const labelSpan = logoutBtn.querySelector('span');
        if (labelSpan) labelSpan.textContent = 'Logging out...';

        fetch('logout.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(res => res.json())
            .then(data => {
                window.location.href = data.redirect || 'login.php';
            })
            .catch(() => {
                window.location.href = 'logout.php';
            });
    });

    // Basic XSS helper
    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
});