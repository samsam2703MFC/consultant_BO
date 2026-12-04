<?php
declare(strict_types=1);

namespace App\Core\Routes\Api;

use App\Controllers\Api\Workshop\AuthController;
use App\Controllers\Api\Workshop\BuyController;
use App\Controllers\Api\Workshop\ColdVisitController;
use App\Controllers\Api\Workshop\DataSheetController;
use App\Controllers\Api\Workshop\DeliveryController;
use App\Controllers\Api\Workshop\DriverController;
use App\Controllers\Api\Workshop\EmployeeController;
use App\Controllers\Api\Workshop\ExecutionController;
use App\Controllers\Api\Workshop\GroupController;
use App\Controllers\Api\Workshop\HalaController;
use App\Controllers\Api\Workshop\ItemController;
use App\Controllers\Api\Workshop\KioskInstructionController;
use App\Controllers\Api\Workshop\ManagerController;
use App\Controllers\Api\Workshop\NewProductController;
use App\Controllers\Api\Workshop\OpenApiController;
use App\Controllers\Api\Workshop\PackingController;
use App\Controllers\Api\Workshop\ParamController;
use App\Controllers\Api\Workshop\PlanningController;
use App\Controllers\Api\Workshop\QualityRoundController;
use App\Controllers\Api\Workshop\ReceivingController;
use App\Controllers\Api\Workshop\SchedulingController;
use App\Controllers\Api\Workshop\ShiftTemplateController;
use App\Controllers\Api\Workshop\TaskMessageController;
use App\Controllers\Api\Workshop\TeamController;
use App\Controllers\Api\Workshop\FinanceController;
use App\Controllers\Api\Workshop\InvoiceController;
use App\Controllers\Api\Workshop\SupplyController;
use App\Controllers\Api\Workshop\TimeStudyController;
use App\Controllers\Api\Workshop\WeekController;
use App\Controllers\Api\Workshop\WorkstationController;

/**
 * Routes de l'API du module atelier, sous {API_BASE_URL}/api/v1/production.
 * permission : null = public, 'auth' = toute personne connectée, sinon la permission exigée.
 */
final class WorkshopApiRoutes
{
    public const PREFIX = '/api/v1/production';

    /** @return list<array{0:string,1:string,2:class-string,3:string,4:?string}> */
    public static function routes(): array
    {
        $read = 'prod.referentiels.read';
        $write = 'prod.referentiels.write';
        return [
            ['GET', '/openapi.json', OpenApiController::class, 'spec', null],
            ['POST', '/auth/login', AuthController::class, 'login', null],
            ['POST', '/auth/refresh', AuthController::class, 'refresh', null],
            ['POST', '/auth/logout', AuthController::class, 'logout', null],
            ['GET', '/auth/me', AuthController::class, 'me', 'auth'],

            ['GET', '/referentiels/groups', GroupController::class, 'list', $read],
            ['POST', '/referentiels/groups', GroupController::class, 'create', $write],
            ['GET', '/referentiels/groups/{id:\d+}', GroupController::class, 'get', $read],
            ['PATCH', '/referentiels/groups/{id:\d+}', GroupController::class, 'update', $write],

            ['GET', '/referentiels/workstations', WorkstationController::class, 'list', $read],
            ['POST', '/referentiels/workstations', WorkstationController::class, 'create', $write],
            ['GET', '/referentiels/workstations/{id:\d+}', WorkstationController::class, 'get', $read],
            ['PATCH', '/referentiels/workstations/{id:\d+}', WorkstationController::class, 'update', $write],

            ['GET', '/referentiels/shift-templates', ShiftTemplateController::class, 'list', $read],
            ['POST', '/referentiels/shift-templates', ShiftTemplateController::class, 'create', $write],
            ['GET', '/referentiels/shift-templates/{id:\d+}', ShiftTemplateController::class, 'get', $read],
            ['PATCH', '/referentiels/shift-templates/{id:\d+}', ShiftTemplateController::class, 'update', $write],

            ['GET', '/referentiels/teams', TeamController::class, 'list', $read],
            ['POST', '/referentiels/teams', TeamController::class, 'create', $write],
            ['GET', '/referentiels/teams/{id:\d+}', TeamController::class, 'get', $read],
            ['PATCH', '/referentiels/teams/{id:\d+}', TeamController::class, 'update', $write],
            ['GET', '/referentiels/teams/{id:\d+}/members', TeamController::class, 'members', $read],
            ['PUT', '/referentiels/teams/{id:\d+}/members', TeamController::class, 'replaceMembers', $write],

            ['GET', '/referentiels/employees', EmployeeController::class, 'list', $read],
            ['GET', '/referentiels/employees/{id:\d+}', EmployeeController::class, 'get', $read],
            ['PATCH', '/referentiels/employees/{id:\d+}', EmployeeController::class, 'update', 'prod.employees.write'],

            ['GET', '/referentiels/params', ParamController::class, 'list', $read],
            ['GET', '/referentiels/params/{code:[a-z0-9_.]+}', ParamController::class, 'get', $read],
            ['PATCH', '/referentiels/params/{code:[a-z0-9_.]+}', ParamController::class, 'update', 'prod.params.write'],

            // Tableau à remplir : données réelles de l'atelier (postes, shifts, équipes, tournées, paramètres).
            ['GET', '/referentiels/data-sheet', DataSheetController::class, 'export', $read],
            ['POST', '/referentiels/data-sheet/preview', DataSheetController::class, 'preview', $write],
            ['POST', '/referentiels/data-sheet/apply', DataSheetController::class, 'apply', $write],

            ['GET', '/produits/items', ItemController::class, 'list', 'prod.products.read'],
            ['POST', '/produits/items', ItemController::class, 'create', 'prod.products.write'],
            ['GET', '/produits/candidates', ItemController::class, 'candidates', 'prod.products.read'],
            ['GET', '/produits/erp-options', ItemController::class, 'erpOptions', 'prod.products.read'],
            ['GET', '/produits/stock-overview', ItemController::class, 'stockOverview', 'prod.products.read'],
            ['GET', '/produits/stock-suggestions', ItemController::class, 'stockSuggestions', 'prod.products.read'],
            ['POST', '/produits/stock-suggestions/apply', ItemController::class, 'applyStockSuggestions', 'prod.products.write'],
            ['GET', '/produits/items/{id:\d+}', ItemController::class, 'get', 'prod.products.read'],
            ['PATCH', '/produits/items/{id:\d+}/settings', ItemController::class, 'updateSettings', 'prod.products.write'],
            ['PUT', '/produits/items/{id:\d+}/product', ItemController::class, 'updateProduct', 'prod.products.write'],
            ['PUT', '/produits/items/{id:\d+}/logistics', ItemController::class, 'updateLogistics', 'prod.products.write'],
            ['GET', '/produits/items/{id:\d+}/production-summary', ItemController::class, 'productionSummary', 'prod.products.read'],
            ['GET', '/produits/items/{id:\d+}/stock-suggestion', ItemController::class, 'stockSuggestion', 'prod.products.read'],
            ['PUT', '/produits/items/{id:\d+}/routing', ItemController::class, 'replaceRouting', 'prod.products.write'],
            ['PUT', '/produits/items/{id:\d+}/bom-losses', ItemController::class, 'saveBomLosses', 'prod.products.write'],
            ['POST', '/produits/items/{id:\d+}/validate', ItemController::class, 'validate', 'prod.products.write'],
            ['GET', '/produits/items/{id:\d+}/duration', ItemController::class, 'duration', 'prod.products.read'],

            ['GET', '/produits/routing-steps/{id:\d+}/time-studies', TimeStudyController::class, 'list', 'prod.products.read'],
            ['POST', '/produits/routing-steps/{id:\d+}/time-studies', TimeStudyController::class, 'record', 'prod.execution.write'],
            ['PATCH', '/produits/time-studies/{id:\d+}', TimeStudyController::class, 'setExcluded', 'prod.execution.write'],
            ['POST', '/produits/routing-steps/{id:\d+}/apply-standard', TimeStudyController::class, 'applyStandard', 'prod.products.write'],

            ['GET', '/planning/demand', PlanningController::class, 'demand', 'prod.plan.read'],
            ['GET', '/planning/plans', PlanningController::class, 'list', 'prod.plan.read'],
            ['POST', '/planning/plans', PlanningController::class, 'create', 'prod.plan.validate'],
            ['GET', '/planning/plans/{id:\d+}', PlanningController::class, 'get', 'prod.plan.read'],
            ['PATCH', '/planning/plans/{id:\d+}/lines/{lineId:\d+}', PlanningController::class, 'adjustLine', 'prod.plan.validate'],
            ['POST', '/planning/plans/{id:\d+}/validate', PlanningController::class, 'validate', 'prod.plan.validate'],
            ['POST', '/planning/plans/{id:\d+}/schedule', SchedulingController::class, 'schedule', 'prod.plan.validate'],
            ['GET', '/planning/operations', SchedulingController::class, 'operations', 'prod.plan.read'],
            ['PATCH', '/planning/operations/{id:\d+}', SchedulingController::class, 'updateOperation', 'prod.gantt.move'],
            ['GET', '/planning/load', SchedulingController::class, 'load', 'prod.plan.read'],
            ['GET', '/planning/optimizer', SchedulingController::class, 'optimizer', 'prod.plan.read'],
            ['POST', '/planning/optimizer/apply', SchedulingController::class, 'applyOptimizer', 'prod.plan.validate'],
            ['POST', '/planning/simulate', SchedulingController::class, 'simulate', 'prod.plan.read'],
            ['PUT', '/planning/staffing', SchedulingController::class, 'saveStaffing', 'prod.plan.validate'],
            ['GET', '/planning/week', WeekController::class, 'get', 'prod.plan.read'],
            ['GET', '/planning/sheet', WeekController::class, 'sheet', 'prod.plan.read'],
            ['GET', '/planning/team-sheet', WeekController::class, 'teamSheet', 'prod.plan.read'],
            ['GET', '/planning/team-sheet/pdf', WeekController::class, 'teamSheetPdf', 'prod.plan.read'],
            ['GET', '/planning/team-sheet/orders', WeekController::class, 'teamSheetOrders', 'prod.plan.read'],
            ['GET', '/planning/team-sheet/day', WeekController::class, 'teamDay', 'prod.plan.read'],
            ['GET', '/planning/team-sheet/day/pdf', WeekController::class, 'teamDayPdf', 'prod.plan.read'],
            // Kierownik produkcji : karta stanowiska, cele, raport miesięczny, premia, rozmowa, audyt kompetencji.
            ['GET', '/manager/plan', ManagerController::class, 'plan', 'prod.manager.read'],
            ['PUT', '/manager/plan', ManagerController::class, 'savePlan', 'prod.manager.write'],
            ['PUT', '/manager/objectives', ManagerController::class, 'saveObjectives', 'prod.manager.write'],
            ['POST', '/manager/objectives/validate', ManagerController::class, 'validateObjectives', 'prod.manager.write'],
            ['GET', '/manager/report', ManagerController::class, 'report', 'prod.manager.read'],
            ['PUT', '/manager/values', ManagerController::class, 'saveValue', 'prod.manager.report'],
            ['POST', '/manager/haccp', ManagerController::class, 'addHaccp', 'prod.manager.report'],
            ['PATCH', '/manager/haccp/{id:\d+}', ManagerController::class, 'updateHaccp', 'prod.manager.report'],
            ['DELETE', '/manager/haccp/{id:\d+}', ManagerController::class, 'deleteHaccp', 'prod.manager.write'],
            ['PUT', '/manager/launches/{id:\d+}', ManagerController::class, 'saveLaunch', 'prod.manager.report'],
            ['PUT', '/manager/actions', ManagerController::class, 'saveActions', 'prod.manager.report'],
            ['GET', '/manager/bonus', ManagerController::class, 'bonus', 'prod.manager.read'],
            ['GET', '/manager/interview', ManagerController::class, 'interview', 'prod.manager.read'],
            ['GET', '/manager/audits', ManagerController::class, 'audits', 'prod.manager.read'],
            ['POST', '/manager/audits', ManagerController::class, 'addAudit', 'prod.manager.report'],
            // Dostawy surowców (Produkcja) : kto dostarcza co i kiedy — dla planujących produkcję (bez zamawiania).
            ['GET', '/supply/deliveries', DeliveryController::class, 'week', 'prod.plan.read'],
            // Zaopatrzenie : potrzeby z produkcji, surowce (tryb, stany, inwentaryzacja), zamówienia do dostawców, przyjęcia.
            ['GET', '/supply/needs', SupplyController::class, 'needs', 'prod.supply.read'],
            ['GET', '/supply/materials', SupplyController::class, 'materials', 'prod.supply.read'],
            ['PATCH', '/supply/materials/{id:\d+}', SupplyController::class, 'saveMaterial', 'prod.supply.write'],
            ['POST', '/supply/materials/{id:\d+}/count', SupplyController::class, 'addCount', 'prod.supply.write'],
            ['POST', '/supply/materials/counts', SupplyController::class, 'addCounts', 'prod.supply.write'],
            ['POST', '/supply/materials/limits', SupplyController::class, 'suggestLimits', 'prod.supply.write'],
            ['GET', '/supply/orders', SupplyController::class, 'orders', 'prod.supply.read'],
            ['POST', '/supply/orders', SupplyController::class, 'createOrders', 'prod.supply.write'],
            ['GET', '/supply/orders/{id:\d+}', SupplyController::class, 'order', 'prod.supply.read'],
            ['PATCH', '/supply/orders/{id:\d+}', SupplyController::class, 'updateOrder', 'prod.supply.write'],
            ['PUT', '/supply/orders/{id:\d+}/lines', SupplyController::class, 'saveLines', 'prod.supply.write'],
            ['GET', '/supply/orders/{id:\d+}/preview', SupplyController::class, 'preview', 'prod.supply.read'],
            ['POST', '/supply/orders/{id:\d+}/send', SupplyController::class, 'send', 'prod.supply.write'],
            ['POST', '/supply/orders/{id:\d+}/receive', SupplyController::class, 'receive', 'prod.supply.write'],
            ['POST', '/supply/orders/{id:\d+}/cancel', SupplyController::class, 'cancel', 'prod.supply.write'],
            ['DELETE', '/supply/orders/{id:\d+}', SupplyController::class, 'delete', 'prod.supply.write'],
            // Kontrola faktur zakupowych : KSeF / XML / PDF, przypisania nazw dostawcy, porównanie z zamówieniem.
            // Zakupy tygodnia : co kupić, zapytania ofertowe (1–3 dostawców na pozycję), oferty z minimum zamówienia, zamówienie, wyniki.
            ['GET', '/supply/buy/week', BuyController::class, 'week', 'prod.supply.read'],
            ['POST', '/supply/buy/rounds', BuyController::class, 'create', 'prod.supply.write'],
            ['GET', '/supply/buy/rounds/{id:\d+}', BuyController::class, 'detail', 'prod.supply.read'],
            ['PATCH', '/supply/buy/rounds/{id:\d+}', BuyController::class, 'update', 'prod.supply.write'],
            ['DELETE', '/supply/buy/rounds/{id:\d+}', BuyController::class, 'delete', 'prod.supply.write'],
            ['GET', '/supply/buy/rounds/{id:\d+}/preview', BuyController::class, 'preview', 'prod.supply.read'],
            ['POST', '/supply/buy/rounds/{id:\d+}/send', BuyController::class, 'send', 'prod.supply.write'],
            ['POST', '/supply/buy/rounds/{id:\d+}/remind', BuyController::class, 'remind', 'prod.supply.write'],
            ['POST', '/supply/buy/rounds/{id:\d+}/offers', BuyController::class, 'addOffer', 'prod.supply.write'],
            ['POST', '/supply/buy/rounds/{id:\d+}/order', BuyController::class, 'order', 'prod.supply.write'],
            ['POST', '/supply/buy/rounds/{id:\d+}/close', BuyController::class, 'close', 'prod.supply.write'],
            ['GET', '/supply/buy/results', BuyController::class, 'results', 'prod.supply.read'],
            ['GET', '/supply/buy/suppliers', BuyController::class, 'suppliers', 'prod.supply.read'],
            ['PUT', '/supply/buy/materials/{id:\d+}/suppliers', BuyController::class, 'saveSuppliers', 'prod.supply.write'],
            // [432] Obchód chłodni : miejsca dodane w ERP (Magazyn suchy…) — chłodnie z rejestru urządzeń przychodzą same.
            ['POST', '/supply/buy/cold-places', BuyController::class, 'addColdPlace', 'prod.supply.write'],
            ['DELETE', '/supply/buy/cold-places/{id:\d+}', BuyController::class, 'removeColdPlace', 'prod.supply.write'],
            ['GET', '/supply/invoices', InvoiceController::class, 'list', 'prod.supply.read'],
            ['GET', '/supply/invoices/wizard', InvoiceController::class, 'wizard', 'prod.supply.read'],
            ['GET', '/supply/invoices/assistant-status', InvoiceController::class, 'assistantStatus', 'prod.supply.read'],
            ['POST', '/supply/invoices/wizard/check-safe', InvoiceController::class, 'checkSafe', 'prod.supply.write'],
            ['POST', '/supply/invoices/wizard/process', InvoiceController::class, 'processChecked', 'prod.supply.write'],
            ['POST', '/supply/invoices/{id:\d+}/lines/{lineId:\d+}/check', InvoiceController::class, 'checkLine', 'prod.supply.write'],
            ['POST', '/supply/invoices/ksef/search', InvoiceController::class, 'ksefSearch', 'prod.supply.read'],
            ['POST', '/supply/invoices/ksef/import', InvoiceController::class, 'ksefImport', 'prod.supply.write'],
            ['POST', '/supply/invoices/ksef/sync', InvoiceController::class, 'ksefSync', 'prod.supply.write'],
            ['POST', '/supply/invoices/process-ready', InvoiceController::class, 'processReady', 'prod.supply.write'],
            ['POST', '/supply/invoices/upload', InvoiceController::class, 'upload', 'prod.supply.write'],
            ['GET', '/supply/invoices/{id:\d+}', InvoiceController::class, 'detail', 'prod.supply.read'],
            ['GET', '/supply/invoices/{id:\d+}/file', InvoiceController::class, 'file', 'prod.supply.read'],
            ['PATCH', '/supply/invoices/{id:\d+}', InvoiceController::class, 'update', 'prod.supply.write'],
            ['PUT', '/supply/invoices/{id:\d+}/lines', InvoiceController::class, 'saveLines', 'prod.supply.write'],
            ['PUT', '/supply/invoices/{id:\d+}/lines/{lineId:\d+}/map', InvoiceController::class, 'mapLine', 'prod.supply.write'],
            ['PUT', '/supply/invoices/{id:\d+}/map', InvoiceController::class, 'mapLines', 'prod.supply.write'],
            ['POST', '/supply/invoices/{id:\d+}/process', InvoiceController::class, 'process', 'prod.supply.write'],
            ['POST', '/supply/invoices/{id:\d+}/decision', InvoiceController::class, 'decide', 'prod.supply.write'],
            ['POST', '/supply/invoices/{id:\d+}/receive', InvoiceController::class, 'receive', 'prod.supply.write'],
            ['POST', '/supply/invoices/{id:\d+}/prices', InvoiceController::class, 'importPrices', 'prod.supply.write'],
            ['POST', '/supply/invoices/{id:\d+}/price-decisions', InvoiceController::class, 'decidePrices', 'prod.supply.write'],
            // Rodzaj faktury : usługa → Finanse, odrzucona, z powrotem do zaopatrzenia ; reguły dostawców (NIP).
            ['POST', '/supply/invoices/{id:\d+}/classify', InvoiceController::class, 'classify', 'prod.supply.write'],
            ['GET', '/supply/supplier-rules', InvoiceController::class, 'rules', 'prod.supply.read'],
            ['DELETE', '/supply/supplier-rules/{id:\d+}', InvoiceController::class, 'deleteRule', 'prod.supply.write'],
            ['DELETE', '/supply/invoices/{id:\d+}', InvoiceController::class, 'delete', 'prod.supply.write'],
            ['GET', '/supply/mappings', InvoiceController::class, 'mappings', 'prod.supply.read'],
            // Finanse : « Faktury i koszty » (Administracja i fakturowanie) i koszty usług miesiąca → kalkulator kosztów.
            ['GET', '/finance/workspace', FinanceController::class, 'workspace', 'prod.finance.read'],
            ['GET', '/finance/services', FinanceController::class, 'month', 'prod.finance.read'],
            ['POST', '/finance/services', FinanceController::class, 'create', 'prod.finance.write'],
            ['PUT', '/finance/services/marks', FinanceController::class, 'mark', 'prod.finance.write'],
            ['PATCH', '/finance/services/{id:\d+}', FinanceController::class, 'update', 'prod.finance.write'],
            ['POST', '/finance/services/{id:\d+}/decision', FinanceController::class, 'decide', 'prod.finance.write'],
            ['POST', '/finance/services/{id:\d+}/classify', FinanceController::class, 'classify', 'prod.finance.write'],
            ['GET', '/finance/services/{id:\d+}/file', FinanceController::class, 'file', 'prod.finance.read'],
            ['DELETE', '/finance/services/{id:\d+}', FinanceController::class, 'delete', 'prod.finance.write'],
            ['POST', '/finance/months/{ym:\d{4}-\d{2}}/accept-all', FinanceController::class, 'acceptAll', 'prod.finance.write'],
            ['POST', '/finance/months/{ym:\d{4}-\d{2}}/close', FinanceController::class, 'close', 'prod.finance.write'],
            ['POST', '/finance/months/{ym:\d{4}-\d{2}}/reopen', FinanceController::class, 'reopen', 'prod.finance.write'],
            ['DELETE', '/supply/mappings/{id:\d+}', InvoiceController::class, 'deleteMapping', 'prod.supply.write'],
            ['GET', '/supply/prices', InvoiceController::class, 'prices', 'prod.supply.read'],
            ['GET', '/supply/materials/{id:\d+}/prices', InvoiceController::class, 'materialPrices', 'prod.supply.read'],
            ['GET', '/supply/materials/{id:\d+}/price-impact', InvoiceController::class, 'priceImpact', 'prod.supply.read'],
            // Jednostka surowca z formularza przypisania faktury (kg / g / szt / l / ml) — od razu na karcie surowca.
            ['PATCH', '/supply/materials/{id:\d+}/unit', InvoiceController::class, 'changeMaterialUnit', 'prod.supply.write'],
            ['POST', '/planning/week/move', WeekController::class, 'move', 'prod.gantt.move'],
            ['POST', '/planning/week/distribute', WeekController::class, 'distribute', 'prod.gantt.move'],
            ['POST', '/planning/week/pin', WeekController::class, 'pin', 'prod.gantt.move'],
            ['POST', '/planning/week/time', WeekController::class, 'time', 'prod.gantt.move'],
            ['POST', '/planning/week/clear', WeekController::class, 'clear', 'prod.gantt.move'],

            ['GET', '/kiosk/devices', ExecutionController::class, 'devices', 'prod.employees.write'],
            ['GET', '/kiosk/devices/vehicles', ExecutionController::class, 'vehicles', 'prod.employees.write'],
            ['POST', '/kiosk/devices', ExecutionController::class, 'createDevice', 'prod.employees.write'],
            ['PATCH', '/kiosk/devices/{id:\d+}', ExecutionController::class, 'updateDevice', 'prod.employees.write'],
            ['PUT', '/kiosk/employees/{id:\d+}/credentials', ExecutionController::class, 'credentials', 'prod.employees.write'],
            ['GET', '/kiosk/employees', ExecutionController::class, 'employees', 'prod.employees.write'],
            ['GET', '/kiosk/employees/{id:\d+}/timesheet', ExecutionController::class, 'timesheet', 'prod.employees.write'],
            ['PATCH', '/kiosk/clocks/{id:\d+}', ExecutionController::class, 'correctClock', 'prod.employees.write'],
            ['POST', '/kiosk/clocks', ExecutionController::class, 'addClock', 'prod.employees.write'],
            ['GET', '/execution/kpis', ExecutionController::class, 'kpis', 'prod.kpis.read'],
            ['GET', '/execution/cockpit', ExecutionController::class, 'cockpit', 'prod.kpis.read'],
            // Dni z tabletów w ERP : kierownik produkcji poprawia ilości i straty po zatwierdzeniu przez zespół.
            ['GET', '/execution/days', ExecutionController::class, 'days', 'prod.plan.validate'],
            ['GET', '/execution/days/{date:\d{4}-\d{2}-\d{2}}/{group:\d+}', ExecutionController::class, 'dayDetail', 'prod.plan.validate'],
            ['PATCH', '/execution/days/{date:\d{4}-\d{2}-\d{2}}/{group:\d+}/items/{item:\d+}', ExecutionController::class, 'correctLine', 'prod.plan.validate'],
            ['GET', '/execution/days/{date:\d{4}-\d{2}-\d{2}}/{group:\d+}/efficiency', ExecutionController::class, 'dayEfficiency', 'prod.plan.validate'],
            ['GET', '/execution/group-orders', ExecutionController::class, 'groupOrdersBetween', 'prod.products.read'],
            ['PUT', '/execution/days/{date:\d{4}-\d{2}-\d{2}}/{group:\d+}/cleaning', ExecutionController::class, 'dayCleaning', 'prod.plan.validate'],
            ['PATCH', '/execution/waste/{id:\d+}', ExecutionController::class, 'cancelWaste', 'prod.plan.validate'],
            ['POST', '/kiosk/pair', ExecutionController::class, 'pair', null],
            ['GET', '/kiosk/device', ExecutionController::class, 'device', 'kiosk'],
            ['GET', '/kiosk/people', ExecutionController::class, 'people', 'kiosk'],
            // Tablette générique (atelier sans groupe) : groupe → personne → PIN ; le groupe touché part en X-Kiosk-Group.
            ['GET', '/kiosk/groups', ExecutionController::class, 'groups', 'kiosk'],
            ['POST', '/kiosk/identify', ExecutionController::class, 'identify', 'kiosk'],
            ['GET', '/kiosk/me', ExecutionController::class, 'me', 'kiosk_employee'],
            ['PUT', '/kiosk/me/pin', ExecutionController::class, 'changePin', 'kiosk_employee'],
            ['POST', '/kiosk/refresh', ExecutionController::class, 'refresh', 'kiosk_employee'],
            ['POST', '/kiosk/clock', ExecutionController::class, 'clock', 'kiosk_employee'],
            ['POST', '/kiosk/operations/{id:\d+}/start', ExecutionController::class, 'start', 'kiosk_employee'],
            ['POST', '/kiosk/operations/{id:\d+}/pause', ExecutionController::class, 'pause', 'kiosk_employee'],
            ['POST', '/kiosk/operations/{id:\d+}/finish', ExecutionController::class, 'finish', 'kiosk_employee'],
            ['POST', '/kiosk/signatures', ExecutionController::class, 'sign', 'kiosk_employee'],
            // [262] Dzień wolny za nadgodziny : podpis przy odbiciu (tablet biurowy, PIN).
            ['POST', '/kiosk/comps/{id:\d+}/sign', ExecutionController::class, 'signComp', 'kiosk_employee'],
            ['GET', '/kiosk/week', ExecutionController::class, 'week', 'kiosk'],
            // Przyjęcie dostawy na tablecie (karta « Dostawy surowców » zespołu) : bez cen.
            ['GET', '/kiosk/deliveries/{id:\d+}', ExecutionController::class, 'delivery', 'kiosk_employee'],
            ['POST', '/kiosk/deliveries/{id:\d+}/receive', ExecutionController::class, 'receiveDelivery', 'kiosk_employee'],
            ['GET', '/kiosk/production', ExecutionController::class, 'production', 'kiosk_employee'],
            ['POST', '/kiosk/production', ExecutionController::class, 'recordOutput', 'kiosk_employee'],
            ['GET', '/kiosk/production/{id:\d+}', ExecutionController::class, 'output', 'kiosk_employee'],
            ['PATCH', '/kiosk/production/{id:\d+}', ExecutionController::class, 'updateOutput', 'kiosk_employee'],
            ['PUT', '/kiosk/production/{id:\d+}/lots/{material:\d+}', ExecutionController::class, 'outputLot', 'kiosk_employee'],
            ['PUT', '/kiosk/production/{id:\d+}/components/{recipe:\d+}', ExecutionController::class, 'outputComponent', 'kiosk_employee'],
            ['GET', '/kiosk/group-orders', ExecutionController::class, 'groupOrders', 'kiosk_employee'],
            ['POST', '/kiosk/group-orders', ExecutionController::class, 'createGroupOrder', 'kiosk_employee'],
            ['PATCH', '/kiosk/group-orders/{id:\d+}', ExecutionController::class, 'updateGroupOrder', 'kiosk_employee'],
            ['POST', '/kiosk/production/close', ExecutionController::class, 'closeDay', 'kiosk_employee'],
            // Zatwierdzenie linii dnia (plan → zrobione, strata ze zdjęciami na tej samej linii) ; zdjęcia strat od razu.
            ['POST', '/kiosk/production/lines', ExecutionController::class, 'validateLine', 'kiosk_employee'],
            ['POST', '/kiosk/photos', ExecutionController::class, 'uploadPhoto', 'kiosk_employee'],
            // Magazyn grupy : stan, min. / maks., ile wolno jeszcze wyprodukować (formuła Stanu magazynu ERP).
            // Stan magazynu grupy : też na ekranie głównym tabletu (bez PIN) — dane grupy, nie osoby.
            ['GET', '/kiosk/stock', ExecutionController::class, 'stock', 'kiosk'],
            // Reklamacje klientów przyjęte przez biuro na produkty grupy (informacyjnie, bez PIN).
            ['GET', '/kiosk/complaints/summary', ExecutionController::class, 'complaintsSummary', 'kiosk'],
            ['GET', '/kiosk/complaints', ExecutionController::class, 'complaints', 'kiosk'],
            ['GET', '/kiosk/complaints/{id:\d+}/photos', ExecutionController::class, 'complaintPhotos', 'kiosk'],
            ['POST', '/kiosk/complaints/{id:\d+}/seen', ExecutionController::class, 'complaintSeen', 'kiosk_employee'],
            ['GET', '/kiosk/bonus', ExecutionController::class, 'bonus', 'kiosk_employee'],
            ['POST', '/kiosk/waste', ExecutionController::class, 'recordWaste', 'kiosk_employee'],
            ['PATCH', '/kiosk/waste/{id:\d+}', ExecutionController::class, 'updateWaste', 'kiosk_employee'],
            ['GET', '/kiosk/recipes', ExecutionController::class, 'recipes', 'kiosk_employee'],
            ['GET', '/kiosk/recipes/{id:\d+}', ExecutionController::class, 'recipe', 'kiosk_employee'],
            ['GET', '/kiosk/recipes/components/{id:\d+}', ExecutionController::class, 'component', 'kiosk_employee'],
            ['GET', '/kiosk/machines', ExecutionController::class, 'machines', 'kiosk_employee'],
            ['POST', '/kiosk/machines/{id:\d+}/state', ExecutionController::class, 'machineState', 'kiosk_employee'],
            // Nowe produkty (produkty testowe pokazane grupie) : receptura, film, zdjęcia, notatki.
            ['GET', '/kiosk/development', ExecutionController::class, 'development', 'kiosk_employee'],
            ['GET', '/kiosk/development/summary', ExecutionController::class, 'developmentSummary', 'kiosk'],
            ['GET', '/kiosk/development/{id:\d+}', ExecutionController::class, 'developmentProduct', 'kiosk_employee'],
            ['POST', '/kiosk/development/{id:\d+}/trials', ExecutionController::class, 'developmentTrial', 'kiosk_employee'],
            ['POST', '/kiosk/development/{id:\d+}/recipe', ExecutionController::class, 'developmentRecipe', 'kiosk_employee'],
            // [465] B2 « Nowy produkt » de A à Z (droit « recipe_instructions » du poste) : Receptura → Produkt → Kontrola → Pakowanie.
            ['GET', '/kiosk/new-products', NewProductController::class, 'home', 'kiosk_employee'],
            ['POST', '/kiosk/new-products', NewProductController::class, 'create', 'kiosk_employee'],
            ['GET', '/kiosk/new-products/items', NewProductController::class, 'items', 'kiosk_employee'],
            ['GET', '/kiosk/new-products/{id:\d+}', NewProductController::class, 'show', 'kiosk_employee'],
            ['PUT', '/kiosk/new-products/{id:\d+}', NewProductController::class, 'save', 'kiosk_employee'],
            ['POST', '/kiosk/new-products/{id:\d+}/steps', NewProductController::class, 'addStep', 'kiosk_employee'],
            ['DELETE', '/kiosk/new-products/{id:\d+}/steps/{step:\d+}', NewProductController::class, 'removeStep', 'kiosk_employee'],
            ['POST', '/kiosk/new-products/{id:\d+}/quality', NewProductController::class, 'addQuality', 'kiosk_employee'],
            ['DELETE', '/kiosk/new-products/{id:\d+}/quality/{ref:\d+}', NewProductController::class, 'removeQuality', 'kiosk_employee'],
            ['POST', '/kiosk/new-products/{id:\d+}/photo', NewProductController::class, 'photo', 'kiosk_employee'],
            ['GET', '/kiosk/new-products/{id:\d+}/photos/{photo:\d+}', NewProductController::class, 'showPhoto', 'kiosk_employee'],
            ['POST', '/kiosk/new-products/{id:\d+}/send', NewProductController::class, 'send', 'kiosk_employee'],
            ['GET', '/kiosk/quality', ExecutionController::class, 'quality', 'kiosk_employee'],
            ['POST', '/kiosk/quality/batches/{id:\d+}', ExecutionController::class, 'qualityCheck', 'kiosk_employee'],
            ['POST', '/kiosk/quality/reports', ExecutionController::class, 'qualityReport', 'kiosk_employee'],
            ['GET', '/kiosk/qr', ExecutionController::class, 'qr', 'kiosk'],
            // Tablette de bureau (mode office) : section → nom → QR personnel (personne + jour) validé au téléphone.
            ['GET', '/kiosk/office/sections', ExecutionController::class, 'officeSections', 'kiosk'],
            ['POST', '/kiosk/office/qr', ExecutionController::class, 'officeQr', 'kiosk'],
            ['POST', '/kiosk/office/pin', ExecutionController::class, 'officeFirstPin', 'kiosk'],
            ['POST', '/kiosk/office/login', ExecutionController::class, 'officeLogin', 'kiosk'],
            ['GET', '/kiosk/office/search', ExecutionController::class, 'officeSearch', 'kiosk'],
            ['GET', '/kiosk/office/status', ExecutionController::class, 'officeStatus', 'kiosk'],
            // Tablet kierowcy (tablet w trybie « driver ») : trasa dnia, potwierdzenia dostaw, dokumenty — po wybraniu
            // kierowcy z listy i jego PIN-ie (/kiosk/people, /kiosk/identify), jak na tablecie pracowni.
            // Tournées du jour avant l'identification : tournée → chauffeur → PIN (27/10/2026).
            ['GET', '/driver/tours', DriverController::class, 'tours', 'kiosk'],
            ['GET', '/driver/day', DriverController::class, 'day', 'kiosk_employee'],
            ['POST', '/driver/run', DriverController::class, 'run', 'kiosk_employee'],
            ['GET', '/driver/loading', DriverController::class, 'loading', 'kiosk_employee'],
            ['POST', '/driver/loading/checks', DriverController::class, 'loadingCheck', 'kiosk_employee'],
            // Tablet pakowania (28/10/2026) : pakowanie i paletyzacja — każdy sparowany tablet, bez PIN.
            ['GET', '/kiosk/packing', PackingController::class, 'show', 'kiosk'],
            ['PUT', '/kiosk/packing/{id:\d+}', PackingController::class, 'set', 'kiosk'],
            ['GET', '/kiosk/pallets', PackingController::class, 'pallets', 'kiosk'],
            ['POST', '/kiosk/pallets/entries', PackingController::class, 'addPallet', 'kiosk'],
            ['DELETE', '/kiosk/pallets/entries/{id:\d+}', PackingController::class, 'deletePallet', 'kiosk'],
            // Tryb « Przyjęcia » tabletu pakowania [230] : kontrola przyjęć dnia (dostawy z zamówień, OK / niezgodność, zdjęcia).
            ['GET', '/kiosk/receiving', ReceivingController::class, 'day', 'kiosk'],
            ['GET', '/kiosk/receiving/orders/{id:\d+}', ReceivingController::class, 'order', 'kiosk'],
            ['POST', '/kiosk/receiving/orders/{id:\d+}', ReceivingController::class, 'check', 'kiosk'],
            // Komunikaty kierownika produkcji [232] (tablica « Zadania zespołu ») : tablet grupy, pakowania, kierowcy ; « Przeczytane » PIN-em.
            // [409–411] Tablet hali « Mój dzień » : ścieżka dnia grupy (makieta A–G), « Pomoc », widok « Zmiana » brygadzisty (H).
            ['GET', '/kiosk/hala/day', HalaController::class, 'day', 'kiosk_employee'],
            ['PUT', '/kiosk/hala/made/{id:\d+}', HalaController::class, 'made', 'kiosk_employee'],
            ['POST', '/kiosk/hala/steps', HalaController::class, 'step', 'kiosk_employee'],
            ['POST', '/kiosk/hala/bags', HalaController::class, 'scan', 'kiosk_employee'],
            ['POST', '/kiosk/hala/chill', HalaController::class, 'chillStart', 'kiosk_employee'],
            ['PUT', '/kiosk/hala/chill/{id:\d+}', HalaController::class, 'chillMeasure', 'kiosk_employee'],
            ['PUT', '/kiosk/hala/clean/{id:\d+}', HalaController::class, 'clean', 'kiosk_employee'],
            ['POST', '/kiosk/hala/close', HalaController::class, 'close', 'kiosk_employee'],
            ['GET', '/kiosk/hala/help', HalaController::class, 'helpState', 'kiosk_employee'],
            ['POST', '/kiosk/hala/help', HalaController::class, 'help', 'kiosk_employee'],
            ['PATCH', '/kiosk/hala/help/{id:\d+}', HalaController::class, 'helpAction', 'kiosk_employee'],
            ['GET', '/kiosk/hala/shift', HalaController::class, 'shift', 'kiosk_employee'],
            ['POST', '/kiosk/hala/shift/validate', HalaController::class, 'validateShift', 'kiosk_employee'],
            ['GET', '/kiosk/hala/photos/{id:\d+}', HalaController::class, 'photo', 'kiosk'],
            ['GET', '/kiosk/messages', TaskMessageController::class, 'list', 'kiosk'],
            ['POST', '/kiosk/messages/{id:\d+}/read', TaskMessageController::class, 'read', 'kiosk'],
            ['POST', '/driver/stops', DriverController::class, 'stop', 'kiosk_employee'],
            ['POST', '/driver/photos', DriverController::class, 'photo', 'kiosk_employee'],
            ['POST', '/driver/pallets', DriverController::class, 'palletScan', 'kiosk_employee'],
            ['POST', '/driver/incidents', DriverController::class, 'incident', 'kiosk_employee'],
            ['GET', '/driver/stop-document', DriverController::class, 'stopDocument', 'kiosk_employee'],
            ['GET', '/driver/report', DriverController::class, 'report', 'kiosk_employee'],
            ['GET', '/driver/documents', DriverController::class, 'documents', 'kiosk_employee'],
            ['GET', '/kiosk/phone/people', ExecutionController::class, 'phonePeople', 'qr'],
            ['POST', '/kiosk/phone/enroll', ExecutionController::class, 'enrollPhone', 'qr'],
            ['GET', '/kiosk/phone/me', ExecutionController::class, 'phoneMe', 'phone'],
            ['POST', '/kiosk/phone/clock', ExecutionController::class, 'clock', 'phone'],
            ['POST', '/kiosk/phone/signatures', ExecutionController::class, 'sign', 'phone'],
            ['POST', '/kiosk/phone/comps/{id:\d+}/sign', ExecutionController::class, 'signComp', 'phone'],
            // [288] Urlop z telefonu (makieta 49) : saldo, wniosek od–do, « Moje urlopy », anulowanie wniosku do zatwierdzenia.
            // [300] Logowanie do ERP kodem QR ze strony logowania : podgląd i zatwierdzenie (po odbiciu wejścia).
            ['GET', '/kiosk/phone/erp-login', ExecutionController::class, 'erpLoginPreview', 'phone'],
            ['POST', '/kiosk/phone/erp-login', ExecutionController::class, 'erpLogin', 'phone'],
            ['GET', '/kiosk/phone/leave', ExecutionController::class, 'phoneLeave', 'phone'],
            ['POST', '/kiosk/phone/leave', ExecutionController::class, 'requestLeave', 'phone'],
            ['DELETE', '/kiosk/phone/leave/{id:\d+}', ExecutionController::class, 'cancelLeave', 'phone'],
            ['DELETE', '/kiosk/employees/{id:\d+}/phones', ExecutionController::class, 'revokePhones', 'prod.employees.write'],
            // Pytania przy wejściu / wyjściu (« OK, zatwierdzam »)
            ['GET', '/kiosk/clock-questions', ExecutionController::class, 'clockQuestions', 'prod.employees.write'],
            ['POST', '/kiosk/clock-questions', ExecutionController::class, 'createClockQuestion', 'prod.employees.write'],
            ['PATCH', '/kiosk/clock-questions/{id:\d+}', ExecutionController::class, 'updateClockQuestion', 'prod.employees.write'],
            ['DELETE', '/kiosk/clock-questions/{id:\d+}', ExecutionController::class, 'deleteClockQuestion', 'prod.employees.write'],
            // [415] Tablet jakości Kierownika produkcji (/tablet/quality) : osoby (Kierownik produkcji, Jakość), obchód dnia, kontrola
            // partii (waga, wygląd, worki, próbka), brak skanu wysłany grupie ; [416] śledzenie partii, PDF, wstrzymanie partii.
            ['GET', '/kiosk/quality-round/people', QualityRoundController::class, 'people', 'kiosk'],
            ['GET', '/kiosk/quality-round', QualityRoundController::class, 'show', 'kiosk_employee'],
            ['GET', '/kiosk/quality-round/batches/{id:\d+}', QualityRoundController::class, 'batch', 'kiosk_employee'],
            ['POST', '/kiosk/quality-round/batches/{id:\d+}/controls', QualityRoundController::class, 'control', 'kiosk_employee'],
            ['PUT', '/kiosk/quality-round/batches/{id:\d+}/lots/{material:\d+}', QualityRoundController::class, 'lot', 'kiosk_employee'],
            ['POST', '/kiosk/quality-round/batches/{id:\d+}/lot-requests', QualityRoundController::class, 'requestLots', 'kiosk_employee'],
            ['POST', '/kiosk/quality-round/batches/{id:\d+}/sample', QualityRoundController::class, 'sample', 'kiosk_employee'],
            ['POST', '/kiosk/quality-round/photos', QualityRoundController::class, 'photo', 'kiosk_employee'],
            ['GET', '/kiosk/quality-round/trace', QualityRoundController::class, 'scan', 'kiosk_employee'],
            ['GET', '/kiosk/quality-round/trace/{id:\d+}', QualityRoundController::class, 'trace', 'kiosk_employee'],
            ['GET', '/kiosk/quality-round/trace/{id:\d+}/pdf', QualityRoundController::class, 'pdf', 'kiosk_employee'],
            ['POST', '/kiosk/quality-round/trace/{id:\d+}/hold', QualityRoundController::class, 'hold', 'kiosk_employee'],
            ['POST', '/kiosk/quality-round/holds/{id:\d+}/release', QualityRoundController::class, 'release', 'kiosk_employee'],
            // [465] Instrukcje receptur (zakładka Receptury) : wersja zatwierdzona krok po kroku ; « Nagraj instrukcję » (etapy,
            // wzorce Dobry / Niedobry do szkicu) tylko dla stanowisk z prawem « recipe_instructions » ; zdjęcia instrukcji.
            ['GET', '/kiosk/recipe-instructions/{id:\d+}', KioskInstructionController::class, 'show', 'kiosk_employee'],
            ['POST', '/kiosk/recipe-instructions/{id:\d+}/steps', KioskInstructionController::class, 'step', 'kiosk_employee'],
            ['POST', '/kiosk/recipe-instructions/{id:\d+}/quality', KioskInstructionController::class, 'quality', 'kiosk_employee'],
            ['GET', '/kiosk/recipe-instructions/photos/{id:\d+}', KioskInstructionController::class, 'photo', 'kiosk'],
            // [432] Obchód chłodni przed zakupami (tablet jakości) : miejsca, jedno miejsce, « Zapisz chłodnię », surowce miejsca.
            ['GET', '/kiosk/cold-visit', ColdVisitController::class, 'home', 'kiosk_employee'],
            ['GET', '/kiosk/cold-visit/materials', ColdVisitController::class, 'search', 'kiosk_employee'],
            ['GET', '/kiosk/cold-visit/places/{id:\d+}', ColdVisitController::class, 'place', 'kiosk_employee'],
            ['POST', '/kiosk/cold-visit/places/{id:\d+}', ColdVisitController::class, 'save', 'kiosk_employee'],
            ['PUT', '/kiosk/cold-visit/places/{id:\d+}/materials/{material:\d+}', ColdVisitController::class, 'assign', 'kiosk_employee'],
            ['DELETE', '/kiosk/cold-visit/places/{id:\d+}/materials/{material:\d+}', ColdVisitController::class, 'unassign', 'kiosk_employee'],
        ];
    }

    public static function dispatcher(): \FastRoute\Dispatcher
    {
        return \FastRoute\simpleDispatcher(function (\FastRoute\RouteCollector $r) {
            foreach (self::routes() as [$method, $path, $controller, $action, $permission]) {
                $r->addRoute($method, $path, ['controller' => $controller, 'method' => $action, 'permission' => $permission]);
            }
        });
    }
}
