# utomo.app (PaaS — PostgreSQL)

Developer-first PostgreSQL Database-as-a-Service (DBaaS) comprising Platform Core, Database Cloud, and Database Studio.

## Identity, Tenancy & Commercial

**Principal**:
An authenticated human user or service identity that initiates platform actions.
_Avoid_: Account, user account, login

**Tenant**:
The ownership, security-isolation, and commercial billing boundary that owns **Projects** (either personal or organization-scoped).
_Avoid_: Account, workspace, customer record

**Project**:
A logical grouping of **Database Resources** owned by exactly one **Tenant** at a time.
_Avoid_: Environment, app, folder

**Payer**:
The party commercially responsible for a **Tenant**'s charges or benefits; distinct from resource ownership and native PostgreSQL authority.
_Avoid_: Owner, billing user

**Founding 20** *(formerly Founding 50 in historical archive)*:
The promotional beta cohort granting the first 20 eligible **Tenants** six free Pro months (maximum 120 subscription-months total), with no automatic paid conversion upon expiry (`ADR 0010`).
_Avoid_: Unlimited free tier, lifetime beta

## Database Cloud & Lifecycle

**Database Resource**:
A managed PostgreSQL logical database belonging to a **Project**, identified by both a stable identifier and its current **Generation**.
_Avoid_: DB name, instance name, endpoint

**Generation**:
The monotonic version identifying a distinct lifecycle incarnation of a **Database Resource**, ensuring stale commands or credentials cannot target a recreated resource that reuses the same name.
_Avoid_: Version, revision

**Activation**:
A qualifying authenticated external PostgreSQL connection to a **Database Resource** after independently verified provisioning. Signup, payment, internal health probes, and Studio-only activity do not qualify.
_Avoid_: Onboarding complete, ready, first login

**Operation Intent**:
A durable, authorized request to mutate platform or database state, recorded independently of execution attempts, acknowledgements, and verified outcomes.
_Avoid_: Job, task, command

**Outcome Evidence**:
An independently attributable observation of the actual resulting state on the data plane or external system, separate from an acknowledgement or desired state.
_Avoid_: Status flag, webhook ACK

**Redacted Audit Event**:
An append-only, attributable record of an actor, scope, generation, and outcome that strictly excludes raw SQL, literals, parameters, customer rows, credentials, and payment secrets.
_Avoid_: Debug log, request log

## Database Studio

**Database Studio**:
The browser-based workspace for inspecting and operating on a **Database Resource** through separated **Authority Modes**. Activity initiated exclusively inside Database Studio never counts as **Activation**.
_Avoid_: Admin console, pgAdmin clone, raw DB shell

**Authority Mode**:
A distinct, non-inheriting operational capability boundary inside **Database Studio** (`Explorer`, `Schema`, `Data`, `SQL`, `Insights`). Visibility or permission in one mode never grants authority in another.
_Avoid_: Tab permission, Studio role, super-mode

## Operations, Admission & Collaboration

**Admission Gate**:
The fail-closed per-node check (`P + B + W + M + H <= U` plus the `admission_paused` switch) that must pass before accepting new **Database Resource** provisioning, independent of commercial entitlement or **Founding 20** eligibility.
_Avoid_: Waitlist, auto-scaler, tier quota

**Organization Invitation**:
A time-bound, single-use, hash-stored offer allowing a **Principal** to join an organization **Tenant** with a scoped role (`admin` or `member`). Accepting an invitation never transfers ownership or **Payer** responsibility.
_Avoid_: Share link, team pass, account merge
