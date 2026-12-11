# Connecting the hub to your ERP (read-only)

Written for the Claude session. The person has named their ERP in HANDOFF.md step 1. This
guide turns that answer into (a) a short list of questions for their IT department or ERP
vendor, (b) a request for **read-only** access, and (c) the first tables or API objects
that give useful production, scheduling, logistics and sales pages.

Everything here starts read-only. The hub reads; the ERP stays the only place where data is
entered. That is what makes the request easy for IT to say yes to, and it means nothing
the hub does can damage the ERP.

## 1. What to find out

HANDOFF.md step 1, question 4, already asked three things: which ERP it is (the name on
its login screen is enough), whether it runs on a server at the company ("on-premises") or
is hosted by the vendor or a partner ("cloud" / "hosted"; if they log in through a web
address that is not on the company network, it is hosted), and who looks after it (an
internal IT person, an outside IT company, or the ERP vendor's partner, the "reseller":
that is who the request goes to).

Ask two follow-ups now, in one message. If the person does not know an answer, that is
fine: it becomes a question for IT.

1. **Which database engine is underneath, if they know?** Usually Microsoft SQL Server;
   sometimes Oracle, PostgreSQL, MySQL, SAP HANA, Pervasive/Actian Zen, ProvideX, or a
   proprietary file system (OSAS, QuickBooks Desktop, older Sage lines).
2. **Does anyone already pull data out of it?** An Excel refresh, a Crystal Report, a
   Power BI dashboard, an Access database: whoever set that up already has a working path
   (an ODBC connection, a read-only login, a report server) that the hub can reuse.

Then find the ERP in section 4 below, read its card, and give the person the IT
questions from section 2 filled in for their ERP. Do this **right after step 1**, before
installing anything, because getting access can take days while the install takes hours.

## 2. Questions for IT (fill the card's answers in first)

Give the person this list to send. Replace the bracketed parts from the ERP's card. Keep
question 1 even when the ERP is known: IT's answer confirms it. When the ERP is not known,
leave out its "As far as we know" part.

> We are setting up an internal dashboard hub on our office network that **only reads**
> from [ERP name, or "our business system"]. It will run on [this computer / server name
> (the name or address chosen in HANDOFF.md step 2; say "a computer on our network" if
> not chosen yet)].
>
> 1. Which system is this and what database is underneath? (As far as we know: [ERP name]
>    on [engine from the card].)
> 2. Is it installed on our own server or hosted? If hosted, by whom?
> 3. What is the database server's name, and which port does it use?
> 4. Can you create a **read-only** database login for the hub (SELECT only, on
>    [tables or schema from the card]), or an ODBC data source that uses one? If direct
>    database access is not allowed, is there a reporting copy (replica, data warehouse,
>    "BI database", nightly export) we can read instead?
> 5. If the system is cloud-hosted: does our licence include the [API / connector name from
>    the card]? Is there a cost for an extra "integration user" or API licence, and who
>    issues the credentials?
> 6. Are there hours we must avoid (month-end close, nightly posting, backups)?
> 7. Who owns the customer, item and order data, and is there any field we must not show
>    (costs, margins, employee pay)?
> 8. Can you open the firewall from [hub machine] to the database or API, on that port
>    only?

Tell the person: the answers to 3, 4 and 5 decide whether the hub connects directly, through
a reporting copy, or through the ERP's web API. All three work; direct is simplest.

## 3. The three ways in, and what each costs

| Path | When it is used | Typical cost | Hub side |
|---|---|---|---|
| **Direct read-only SQL login** (or ODBC) | On-premises ERPs on SQL Server, Oracle, PostgreSQL, MySQL, HANA; most on-premises systems allow it | Usually none: the database is already licensed. Some vendors (Sage 100 ProvideX, OSAS BBj, Actian Zen) ship an ODBC driver whose seat counts against a licence | `pdo_sqlsrv`, `pdo_odbc`, `pdo_pgsql`, `mysqli` — see [building-pages.md](building-pages.md#connecting-your-own-data) |
| **Reporting copy** (replica, "BI" database, data lake export, nightly CSV) | When IT will not open the live database, or the vendor hosts it and offers a copy | From free (nightly export to a share) to a monthly fee (replica or warehouse). Cloud vendors often charge for this | Same as direct, pointed at the copy; or the CSV snippet in building-pages.md |
| **Vendor web API** (REST/OData/SOAP) | Cloud ERPs where there is no database access at all; also on-premises systems that prefer it | Often needs an "integration" or "API" user licence, or a tier of the subscription; some vendors meter calls | The REST snippet in building-pages.md; cache results in a hub table so pages stay fast |

Two more things to tell the person:

- **A read-only login cannot change anything in the ERP.** If IT is nervous, offer the
  reporting-copy path, or a login that can see only the few tables the pages need.
- **The hub should copy, not query live, for anything heavy.** A page that reads ten open
  orders can hit the ERP directly. A sales-history chart should read from a hub table that a
  scheduled script refreshes every night. Direct queries against a busy production database
  at month-end make IT unhappy. Keep queries small, add `LIMIT`/`TOP`, and never write.

## 4. ERP cards

Each card: where it runs, what is underneath, how to get in read-only, what the request to
IT should ask for, cost notes, and starting objects for the four areas (sales, production,
scheduling, logistics). **Table names are starting points, not promises.** Versions,
add-ons and customisations rename and reshape things. Once connected, list the real
tables first (`INFORMATION_SCHEMA.TABLES`, `SELECT TOP 5 *`, or the API's metadata
document) and check a few rows against a screen in the ERP before building a page.

If the ERP is not listed, use the "Unknown or custom system" card at the end.

### Microsoft Dynamics 365 Business Central (and Dynamics NAV)

- **Runs:** cloud (Microsoft-hosted SaaS) is the norm now; NAV and "BC on-premises" run on
  the company's SQL Server.
- **Read-only path:** cloud → OData v4 web services or the standard REST APIs
  (`api/v2.0`) with an Entra app registration or a Web Service Access Key; on-premises →
  a SQL Server login with `db_datareader`, or the same web services.
- **Ask IT for:** cloud: an API-enabled user or app registration with read scopes, and the
  company name shown in the URL; on-prem: SQL Server name, database name, read-only login.
- **Cost:** API access is included in BC licences (Team Member licences can read). A
  "Dynamics 365 Business Central Essentials" user is the usual integration identity. No
  direct database access exists for the cloud edition at any price; a warehouse copy goes
  through Azure Synapse Link / Fabric (Azure cost).
- **Starting objects (SQL on-prem: tables are prefixed with the company name, e.g.
  `[CRONUS$Sales Header$437dbf0e-…]`; API: entities):** customers `Customer` (18) /
  `customers`; items `Item` (27) / `items`; open sales `Sales Header` (36) + `Sales Line`
  (37) / `salesOrders`, `salesOrderLines`; posted shipments `Sales Shipment Header` (110)
  + `Sales Shipment Line` (111) / `salesShipments`; invoices `Sales Invoice Header` (112);
  production `Production Order` (5405), `Prod. Order Line` (5406), `Prod. Order Routing
  Line` (5409), `Prod. Order Component` (5407); capacity `Prod. Order Capacity Need`
  (5410), `Work Center` (99000754), `Machine Center` (99000758).

### Microsoft Dynamics 365 Finance & Supply Chain (formerly AX)

- **Runs:** cloud (Microsoft-hosted); some AX 2012 installs are still on-premises SQL Server.
- **Read-only path:** cloud → OData data entities (`/data/SalesOrderHeadersV2` …) with an
  Entra app registration; **Bring Your Own Database (BYOD)** or Synapse Link exports
  entities to an Azure SQL database the hub can read with `pdo_sqlsrv`; AX 2012 → SQL
  Server read-only login on the AX database.
- **Ask IT for:** which option they already use for Power BI; an app registration with
  read permission, or the BYOD/Synapse SQL endpoint and a read-only login.
- **Cost:** OData included; BYOD/Synapse incurs Azure storage and compute; a Team Member or
  Operations Activity licence for the integration identity.
- **Starting objects (AX 2012 tables / F&SC entities):** `CustTable`/`CustomersV3`;
  `InventTable`/`ReleasedProductsV2`; `SalesTable` + `SalesLine` /
  `SalesOrderHeadersV2`, `SalesOrderLinesV2`; shipments `WHSShipmentTable`,
  `CustPackingSlipJour`; production `ProdTable`, `ProdBOM`, `ProdRoute`,
  `ProdRouteJob` / `ProductionOrderHeaders`; scheduling `WrkCtrTable`, `WrkCtrCapRes`.

### Microsoft Dynamics GP

- **Runs:** on-premises SQL Server (one database per company, `DYNAMICS` shared).
- **Read-only path:** SQL Server login with `db_datareader` on the company database; GP
  ships hundreds of reporting views (names like `SalesTransactions`, `Customers`).
- **Ask IT for:** server, company database name (e.g. `TWO`), read-only login.
- **Cost:** none beyond the existing SQL Server. GP is end-of-life for new sales; many sites
  are planning a move, so keep the hub's SQL in a few files that are easy to re-point.
- **Starting objects:** customers `RM00101`; items `IV00101`, on-hand `IV00102`; open
  sales documents `SOP10100` (header) + `SOP10200` (lines); history `SOP30200` +
  `SOP30300`; ship-to `SOP10106`. Manufacturing module: work orders `WO010032`, routing
  `WR010130`, picklist `PK010033`. Use the views in the `dbo` schema when they exist.

### SAP Business One

- **Runs:** on-premises or partner-hosted, on Microsoft SQL Server or SAP HANA.
- **Read-only path:** SQL Server login with `db_datareader` (or a HANA read-only user plus
  the HANA ODBC driver); the **Service Layer** REST API is the alternative.
- **Ask IT for:** server and company database name (e.g. `SBO_COMPANY`), read-only login.
  Partner-hosted sites usually allow a VPN plus read-only SQL.
- **Cost:** none for SQL reads. Service Layer calls need a named or an "Indirect Access"
  licence depending on contract; ask the partner.
- **Starting objects:** customers `OCRD` (`CardType='C'`); items `OITM`, warehouse stock
  `OITW`; sales orders `ORDR` + `RDR1`; deliveries `ODLN` + `DLN1`; invoices `OINV` +
  `INV1`; production orders `OWOR` + `WOR1` (`Status` R=released, L=closed); resources
  `ORSC`; `OWOR.DueDate` and `ORDR.DocDueDate` drive a simple schedule board.

### SAP S/4HANA and SAP ECC

- **Runs:** on-premises, private cloud or SAP-hosted public cloud (S/4HANA Cloud).
- **Read-only path:** direct database access is normally prohibited by SAP's licence and by
  the IT team. Use OData services / CDS views (`API_SALES_ORDER_SRV`,
  `API_PRODUCTION_ORDER_2_SRV`, `API_OUTBOUND_DELIVERY_SRV`), an existing BW/BI or
  "SAP Datasphere" extract, or an export that the SAP team already produces.
- **Ask IT for:** a communication user with read-only scopes on the named OData services,
  or a copy of the extracts their reporting team already uses.
- **Cost:** OData is included; "indirect/digital access" licensing can apply to systems that
  *write* into SAP, not to reads, but confirm with the SAP account manager. Expect a
  change-request process rather than a quick login.
- **Starting objects (table names for orientation only; you will read via API or extract):**
  customers `KNA1`; materials `MARA`, `MARC`, stock `MARD`; sales orders `VBAK` + `VBAP`,
  schedule lines `VBEP`; deliveries `LIKP` + `LIPS`; production orders `AFKO`, `AFPO`,
  operations `AFVC`/`AFVV`; work centres `CRHD`.

### Oracle NetSuite

- **Runs:** cloud only.
- **Read-only path:** **SuiteAnalytics Connect** (an ODBC/JDBC driver over the
  `NetSuite2.com` data source) gives read-only SQL; otherwise SuiteTalk REST/SOAP or
  saved searches exported on a schedule.
- **Ask IT for:** whether SuiteAnalytics Connect is licensed, a role limited to read, and a
  token (TBA) for the hub's integration user.
- **Cost:** SuiteAnalytics Connect is a paid add-on in most contracts (five-figure per year
  is common); REST is included but needs a licensed user and is slower for bulk reads.
- **Starting objects (SuiteAnalytics Connect / `NetSuite2.com` schema):** `customer`,
  `item`, `transaction` (`type='SalesOrd'`, `'ItemShip'`, `'CustInvc'`, `'WorkOrd'`) +
  `transactionline`; `inventoryitemlocations` for on-hand; work-order operations are in
  `transaction` with `type='WorkOrd'` and the manufacturing routing tables (`manufacturingrouting`).

### Epicor Kinetic (Epicor ERP 10)

- **Runs:** on-premises SQL Server or Epicor-hosted cloud.
- **Read-only path:** on-prem → SQL login with `db_datareader` on the ERP database (the
  `Erp` schema); cloud → **REST API v2** with Business Activity Queries (BAQ) built in the
  ERP and read by the hub (`/api/v2/odata/<company>/BaqSvc/<BAQ>`).
- **Ask IT for:** server/database and read-only login, or an API key plus a user with the
  BAQ security group; ask them to publish a BAQ per page if cloud.
- **Cost:** SQL reads free on-prem; REST included, but the integration user takes a licence
  seat (ask about a "Web Service" licence type).
- **Starting objects (`Erp` schema):** customers `Customer`; parts `Part`, stock
  `PartWhse`/`PartBin`; orders `OrderHed` + `OrderDtl` + `OrderRel`; shipments
  `ShipHead` + `ShipDtl`; invoices `InvcHead`; jobs `JobHead`, `JobOper`, `JobMtl`,
  `JobAsmbl`; schedule `ResourceTimeUsed`, `JobOper.StartDate`/`DueDate`; resources
  `Resource`, `ResourceGroup`.

### Infor CloudSuite Industrial / SyteLine

- **Runs:** on-premises SQL Server or Infor-hosted multi-tenant cloud.
- **Read-only path:** on-prem → SQL login (`db_datareader`) on the application database
  (`<site>_App`); cloud → **IDO REST** (`/IDORequestService/ido/load/<IDO>`) or Infor
  Data Lake / ION extracts.
- **Ask IT for:** database and site name, read-only login; cloud: an IDO service user and
  which IDOs they expose.
- **Cost:** SQL reads free; IDO calls included with a named user; Data Lake is a
  subscription add-on.
- **Starting objects:** customers `customer` + `custaddr`; items `item`, on-hand
  `itemwhse`/`lot_loc`; orders `co` + `coitem`; shipments `co_ship`; jobs `job` (type `J`),
  `jobroute`, `jobmatl`, `jobtran` (labour); schedule `job.start_date`/`end_date`,
  `wc` (work centres), `jrt_sch`.

### Infor VISUAL Manufacturing

- **Runs:** on-premises, SQL Server or Oracle.
- **Read-only path:** database login with read rights.
- **Ask IT for:** server, database, read-only login; the "VISUAL Data Dictionary" PDF.
- **Cost:** none for reads.
- **Starting objects:** `CUSTOMER`; `PART`, `PART_LOCATION`; `CUSTOMER_ORDER` +
  `CUST_ORDER_LINE`; `SHIPPER` + `SHIPPER_LINE`; `WORK_ORDER`, `OPERATION`, `REQUIREMENT`,
  `LABOR_TICKET`; `SHOP_RESOURCE`; `WORK_ORDER.DESIRED_WANT_DATE`.

### Infor M3, LN, Baan

- **Runs:** cloud (M3, LN) or on-premises (LN, Baan).
- **Read-only path:** cloud → ION API / Data Lake or M3 "MI" REST programs; on-prem LN →
  database read login (tables `t<module><table><company>`, e.g. `ttdsls400100`).
- **Ask IT for:** which they already feed Birst/Power BI from; reuse it.
- **Cost:** Data Lake and ION are subscription items; plain LN database reads are free.
- **Starting objects (LN):** customers `tccom100`; items `tcibd001`, stock `twhinr140`;
  sales orders `ttdsls400` + `ttdsls401`; deliveries `twhinh430`; production orders
  `tisfc001`, operations `tisfc010`; work centres `ttcmcs065`. M3: `OCUSMA`, `MITMAS`,
  `OOHEAD`/`OOLINE`, `MWOHED`/`MWOOPE`, `MITBAL`.

### Sage 100 (MAS 90/200)

- **Runs:** on-premises; data in ProvideX files (or "Sage 100 Premium" on SQL Server).
- **Read-only path:** the **Sage 100 ODBC driver** (`SOTAMAS90` DSN) is read-only by
  design; Premium → SQL Server login.
- **Ask IT for:** the ODBC DSN set up on the hub machine (32/64-bit must match PHP), a Sage
  user with read rights to the modules, company code.
- **Cost:** the ODBC driver is included; the connection uses a Sage user licence while open,
  so keep queries short.
- **Starting objects:** `AR_Customer`; `CI_Item`, `IM_ItemWarehouse`; `SO_SalesOrderHeader`
  + `SO_SalesOrderDetail`; `SO_InvoiceHeader`; shipping `SO_ShippingHistoryHeader`;
  Work Order module `WO_WorkOrderMaster`, `WO_WorkOrderOperations` (or `PM_*` in Production
  Management on newer releases).

### Sage 300 (Accpac), Sage 500, Sage X3

- **Runs:** 300 and 500 on-premises SQL Server; X3 on-premises or partner-hosted (SQL
  Server or Oracle).
- **Read-only path:** SQL login with read rights.
- **Ask IT for:** server and company database (300: one per company, e.g. `SAMLTD`; X3:
  one database with a schema per folder).
- **Cost:** none for reads.
- **Starting objects (300):** `ARCUS`; `ICITEM`, `ICILOC`; `OEORDH` + `OEORDD`; `OESHIH` +
  `OESHID`; `OEINVH`. **(X3):** `BPCUSTOMER`; `ITMMASTER`, `STOCK`; `SORDER` + `SORDERQ`
  + `SORDERP`; `SDELIVERY` + `SDELIVERYD`; `MFGHEAD`, `MFGITM`, `MFGOPE`; `WORKSTATIO`.

### Acumatica

- **Runs:** cloud (Acumatica-hosted or partner-hosted) or on-premises SQL Server.
- **Read-only path:** on-prem → SQL login; everywhere → **Generic Inquiries exposed as
  OData** (`/odata/<tenant>/<GI name>`) with a user whose role has only "view" rights, or
  the contract-based REST API.
- **Ask IT for:** a GI per page published to OData, and a read-only user; on-prem also the
  SQL details.
- **Cost:** OData and REST are included; API users consume licence "API users" allowance
  (the Acumatica licence counts concurrent API users).
- **Starting objects:** `Customer`; `InventoryItem`, `INSiteStatus`; `SOOrder` + `SOLine`;
  `SOShipment` + `SOShipLine`; `ARInvoice`; Manufacturing edition `AMProdItem`,
  `AMProdOper`, `AMProdMatl`, `AMWC` (work centres), `AMSchdOper`.

### Odoo

- **Runs:** self-hosted (PostgreSQL), Odoo.sh (hosted; no direct DB), Odoo Online (SaaS;
  no DB and no custom code).
- **Read-only path:** self-hosted → a PostgreSQL role with `SELECT` only (`pdo_pgsql`);
  Odoo.sh and Online → XML-RPC/JSON-RPC (`/xmlrpc/2/object`, `search_read`) with a user
  limited to read access rights.
- **Ask IT for:** PostgreSQL host, database, read-only role; or an API key for a
  read-only Odoo user.
- **Cost:** none for self-hosted; RPC is included in all editions.
- **Starting objects (PostgreSQL tables / models):** `res_partner`;
  `product_template`/`product_product`, `stock_quant`; `sale_order` + `sale_order_line`;
  `stock_picking` + `stock_move` (deliveries: `picking_type_code='outgoing'`);
  `account_move` (invoices); `mrp_production`, `mrp_workorder`, `mrp_workcenter`;
  `mrp_workorder.date_planned_start` for the schedule.

### QuickBooks (Desktop / Enterprise and Online)

- **Runs:** Desktop on a company PC or server (proprietary file); Online in the cloud.
- **Read-only path:** Desktop → the **QODBC** driver (read-only edition exists) or the
  QuickBooks SDK; Online → the QuickBooks Online REST API (OAuth2).
- **Ask IT for:** Desktop: install QODBC on the hub machine and authorise it in QuickBooks
  (a user with admin rights does this once, with the company file open); Online: a
  developer app with read scopes.
- **Cost:** QODBC is a paid driver (roughly a few hundred US dollars per machine). The
  Online API is free within rate limits.
- **Starting objects:** QODBC `Customer`, `Item`, `SalesOrder` + `SalesOrderLine`,
  `Invoice` + `InvoiceLine`, `InventorySiteItem`; Online API `Customer`, `Item`,
  `Estimate`, `Invoice`, `SalesReceipt` (no sales orders in Online). QuickBooks has no
  manufacturing: production data lives in whatever add-on they use (Fishbowl, Katana,
  MISys, spreadsheets).

### Fishbowl Inventory / Fishbowl Manufacturing

- **Runs:** on-premises; MySQL (current) or Firebird (older).
- **Read-only path:** MySQL user with `SELECT` on the Fishbowl database (`mysqli`, same as
  the hub's own database).
- **Ask IT for:** the Fishbowl server address, MySQL port (3305 by default), a read-only
  user.
- **Cost:** none.
- **Starting objects:** `customer`; `product`, `part`, `qtyinventorytotals`; `so` + `soitem`;
  `ship` + `shipitem`; `wo` + `woitem`; `mo` + `moitem`; `so.dateScheduledFulfillment`.

### ECI JobBOSS², JobBOSS (classic), ECI M1

- **Runs:** JobBOSS² is cloud (hosted); JobBOSS classic and M1 are on-premises SQL Server.
- **Read-only path:** on-prem → SQL login with read rights; JobBOSS² → the hosted
  "Data Access"/reporting database ECI provides, or scheduled exports.
- **Ask IT for:** server/database and login; for JobBOSS², ask ECI about the read-only
  reporting database option and its fee.
- **Cost:** on-prem free; JobBOSS² reporting access is a paid option.
- **Starting objects (JobBOSS classic):** `Customer`; `Material`; `Job` (one row per order
  line/job), `Job_Operation`, `Material_Req`; `Delivery` (promised dates), `Packlist` +
  `Packlist_Detail`; `Work_Center`.

### Global Shop Solutions

- **Runs:** on-premises; Actian Zen (Pervasive) or SQL Server.
- **Read-only path:** the Pervasive/Actian ODBC driver (needs an engine seat) or SQL login
  on the SQL Server edition; Global Shop sells a "GS Data Access"/"CRM views" dictionary.
- **Ask IT for:** which engine, the ODBC DSN or SQL login, and the data dictionary PDF.
- **Cost:** Actian ODBC seats are licensed; ask the GSS account manager.
- **Starting objects:** list the real tables first (`V_*` views and `ORDER_HEADER`,
  `ORDER_LINES`, `WORK_ORDER`, `ROUTER`, `INVENTORY`, `CUSTOMER` are typical names).

### Plex (Rockwell)

- **Runs:** cloud only.
- **Read-only path:** the **Plex Developer Portal / Data Source API** (a REST wrapper over
  named "data sources"), or **Plex Intelligence** exports.
- **Ask IT for:** a Plex web-service user, the data-source IDs for sales releases, jobs,
  shipments and inventory, and the API key.
- **Cost:** API access is a subscription item; confirm with the Plex account team.
- **Starting objects:** data sources named like `Customer_Get`, `Part_Get`,
  `Sales_Release_Get`, `Job_Get`, `Shipper_Get`, `Container_Get`; schedules in
  `Production_Schedule_*`.

### Katana, MRPeasy, Cin7, Fulcrum, other cloud SMB manufacturing tools

- **Runs:** cloud only.
- **Read-only path:** REST API with an API key (Katana `api.katanamrp.com`, MRPeasy
  `api.mrpeasy.com`, Cin7 Core/Omni APIs).
- **Ask IT for:** an API key from the account owner; check whether the plan includes API
  access.
- **Cost:** the API is usually in the higher subscription tiers.
- **Starting objects:** `sales_orders`, `manufacturing_orders`, `products`/`variants`,
  `inventory`, `customers`; shipments are part of the sales order in most of these.

### Open Systems OSAS and Traverse (Aptean)

- **Runs:** OSAS on-premises on BBj (proprietary files); Traverse on-premises or hosted on
  SQL Server.
- **Read-only path:** OSAS → the **BBj ODBC driver** (read-only is a property of the
  ODBC user); Traverse → SQL Server login with read rights (tables `tbl…`).
- **Ask IT for:** OSAS: a BBj ODBC licence seat and a read-only ODBC user on the data
  directory; Traverse: server, company database, read-only login.
- **Cost:** BBj ODBC seats are licensed (BASIS); Traverse SQL reads are free.
- **Starting objects:** OSAS files are named by module: `AR` customers, `IN` items, `SO`
  sales order headers/details, `BM` bills of material/kitting; list them
  through the ODBC catalogue. Traverse: `tblArCustomer`, `tblInItem`, `tblInItemLocation`,
  `tblSoTransHeader` + `tblSoTransDetail`, `tblMpProductionOrder`/`tblMpOrder*`,
  `tblRouting*`; confirm names in SQL Server Management Studio.

### Deacom, Macola / Exact, DBA Manufacturing, E2 Shop System, ProShop, others on-premises

- **Runs:** on-premises SQL Server (Macola `dbo` tables, Deacom `dm*` tables, E2 `SQL`
  edition) or hosted by the vendor.
- **Read-only path:** SQL login with read rights; ask for the vendor's data dictionary.
- **Cost:** none for reads; hosted editions may charge for a reporting login.
- **Starting objects:** Macola `OEORDHDR_SQL` + `OEORDLIN_SQL`, `ARCUSFIL_SQL`,
  `IMITMIDX_SQL`, `SFORDFIL_SQL` (shop orders), `SFORDRTG_SQL` (routing). Others: list the
  tables first.

### Unknown or custom system

- **Read-only path:** whichever of the three ways in (section 3) IT offers: usually a
  direct read-only login (SQL or ODBC) when the system runs on a company server, the
  vendor's web API when it is hosted, or a nightly export (CSV) when neither is allowed.
- **Cost:** often none for a read-only login on a company server; an ODBC driver seat, an
  API user or a reporting copy can cost money (section 3). IT or the vendor will know.

1. Ask IT what the database engine is and whether a report writer (Crystal, SSRS, JasperReports)
   or Excel already connects to it. Reuse that path.
2. Ask for a read-only login limited to the schema the reports use.
3. Connect from the hub with the matching PDO driver (see building-pages.md), list the
   tables, and find the four anchors: a customer table, an item table, an order header +
   line pair, and whatever holds production or shipment events (look for columns named
   `due_date`, `ship_date`, `qty_ordered`, `qty_shipped`, `status`).
4. Check three rows of each against a screen in the ERP before building a page.
5. If no database access is possible, ask for a nightly export (CSV) of those four areas
   to a folder the hub machine can read; the CSV snippet in building-pages.md reads it.

## 5. First pages to build (same four for every ERP)

Build these one at a time, each from the skeleton in [building-pages.md](building-pages.md).
Each is one read-only query, limited and sorted, into `hub_grid()`.

1. **Open sales orders** — order, customer, requested date, lines, qty ordered vs shipped,
   status. Sort by requested date. This is the page everybody wants first.
2. **Production schedule / open work orders** — work order, item, qty, work centre or
   line, start and due dates, current operation. Add a colour for late (due date in the
   past, not complete).
3. **Shipments** — today's and this week's shipments: shipment number, order, customer,
   ship-to city/state, carrier, pieces, status. Yesterday's shipments vs the plan is the
   logistics page people check every morning.
4. **Sales by month** — invoiced totals by month for the last 24 months, by customer or
   product group. This one belongs in a hub table refreshed nightly, not a live query.

Keep the ERP connection details in `includes/secrets.php` (for example `ERP_HOST`,
`ERP_DB`, `ERP_USER`, `ERP_PASS`, read with `hub_secrets()`), add one small file such as
`includes/erp.php` that opens the connection and returns `$erp`, and have every page use
it. Then when IT moves the server or renames the database, one file changes.

## 6. Things that bite

- **32-bit vs 64-bit ODBC drivers.** PHP on Windows here is 64-bit; the DSN must be made in
  "ODBC Data Sources (64-bit)" as a **System** DSN, and the driver must be the 64-bit one.
  Some older ERP drivers (Sage 100, QODBC) are 32-bit only; then the hub reads a nightly
  export instead, or IT installs the vendor's 64-bit driver.
- **Firewalls.** Database ports (SQL Server 1433, MySQL 3306, PostgreSQL 5432, Oracle 1521)
  are usually closed between machines. IT opens them for the hub machine only.
- **Case and padding.** Many ERPs store codes padded with spaces or in fixed case. Compare
  with `TRIM()`/`UPPER()` until you have seen the data.
- **Company and site filters.** Multi-company ERPs mix companies in one table; every query
  needs the company/site filter or totals will be wrong.
- **Never write.** Even if the login allows it, the hub does not `INSERT`, `UPDATE` or
  `DELETE` in the ERP. Writing to an ERP correctly is its own project, with the vendor's
  rules on posting, locks and audit trails.
