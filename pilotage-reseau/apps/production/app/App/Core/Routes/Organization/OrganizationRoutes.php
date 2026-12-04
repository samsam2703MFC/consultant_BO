<?php
use FastRoute\RouteCollector;

return function (RouteCollector $r) {
    $c = App\Controllers\Web\Organization\PositionController::class;

    $r->addRoute('GET', '/organization/positions', ['controller' => $c, 'method' => 'positions']);
    $r->addRoute('GET', '/organization/users/{id:\d+}', ['controller' => $c, 'method' => 'userSheet']);
    // Karty stanowisk (fiches de poste) : widok, edycja, zatwierdzenie, pracownicy produkcji, PDF.
    $r->addRoute('GET', '/organization/positions/{id:\d+}', ['controller' => $c, 'method' => 'sheet']);
    $r->addRoute('GET', '/organization/positions/{id:\d+}/sheet.pdf', ['controller' => $c, 'method' => 'sheetPdf']);
    // [422] Wszystkie karty aktywnych stanowisk w jednym PDF (to samo uprawnienie co strona stanowisk).
    $r->addRoute('GET', '/organization/positions/sheets.pdf', ['controller' => $c, 'method' => 'allSheetsPdf']);
    $r->addRoute('PUT', '/ajax/organization/positions/{id:\d+}/sheet', ['controller' => $c, 'method' => 'saveSheet']);
    $r->addRoute('POST', '/ajax/organization/positions/{id:\d+}/sheet/validate', ['controller' => $c, 'method' => 'validateSheet']);
    $r->addRoute('PUT', '/ajax/organization/positions/{id:\d+}/employees', ['controller' => $c, 'method' => 'sheetEmployees']);
    // [368] Struktura i obowiązki : organigram (przeciągnij i upuść) i matryca obowiązek → stanowisko → asystent kontroli.
    $st = App\Controllers\Web\Organization\StructureController::class;
    $r->addRoute('GET', '/organization/structure', ['controller' => $st, 'method' => 'index']);
    $r->addRoute('GET', '/ajax/organization/structure', ['controller' => $st, 'method' => 'data']);
    $r->addRoute('PUT', '/ajax/organization/structure/positions/{id:\d+}', ['controller' => $st, 'method' => 'move']);
    $r->addRoute('POST', '/ajax/organization/duties', ['controller' => $st, 'method' => 'createDuty']);
    $r->addRoute('PUT', '/ajax/organization/duties/{id:\d+}', ['controller' => $st, 'method' => 'updateDuty']);
    $r->addRoute('DELETE', '/ajax/organization/duties/{id:\d+}', ['controller' => $st, 'method' => 'deleteDuty']);
    $r->addRoute('POST', '/ajax/organization/duties/{id:\d+}/task', ['controller' => $st, 'method' => 'addTask']);
    $r->addRoute('POST', '/ajax/organization/duties/import-sheets', ['controller' => $st, 'method' => 'importSheets']);
    $r->addRoute('POST', '/ajax/organization/duties/docx', ['controller' => $st, 'method' => 'parseDocx']);
    $r->addRoute('POST', '/ajax/organization/duties/docx/save', ['controller' => $st, 'method' => 'importDocx']);
    // Uprawnienia stanowisk : które strony widzi każde stanowisko (tylko administrator).
    $r->addRoute('GET', '/organization/access', ['controller' => App\Controllers\Web\Organization\PageAccessController::class, 'method' => 'index']);
    $r->addRoute('PUT', '/ajax/organization/access/{id:\d+}', ['controller' => App\Controllers\Web\Organization\PageAccessController::class, 'method' => 'save']);
    $r->addRoute('PUT', '/ajax/organization/access/{id:\d+}/home', ['controller' => App\Controllers\Web\Organization\PageAccessController::class, 'method' => 'saveHome']);
    $r->addRoute('PUT', '/ajax/organization/menu/{id:\d+}', ['controller' => App\Controllers\Web\Organization\PageAccessController::class, 'method' => 'saveMenu']);
    $r->addRoute('GET', '/home', ['controller' => App\Controllers\Web\Organization\PageAccessController::class, 'method' => 'home']);
    // [239] Sesja administratora (menu pod awatarem) : ERP widziane jak dane stanowisko.
    $r->addRoute('POST', '/ajax/view-session', ['controller' => App\Controllers\Web\Organization\PageAccessController::class, 'method' => 'session']);
    // Aktywność w ERP : zapis z każdej strony (wyświetlenie, puls) i raport administratora z kosztem godziny.
    $r->addRoute('GET', '/organization/activity', ['controller' => App\Controllers\Web\Organization\ActivityController::class, 'method' => 'index']);
    $r->addRoute('POST', '/ajax/activity/view', ['controller' => App\Controllers\Web\Organization\ActivityController::class, 'method' => 'start']);
    $r->addRoute('POST', '/ajax/activity/beat', ['controller' => App\Controllers\Web\Organization\ActivityController::class, 'method' => 'beat']);
    $r->addRoute('PUT', '/ajax/organization/activity/users/{id:\d+}/cost', ['controller' => App\Controllers\Web\Organization\ActivityController::class, 'method' => 'cost']);
    // Plan tygodnia stanowiska (administrator) : dni, minuty, link, czas rzeczywisty ; Dzisiaj « Mój tydzień » go pokazuje.
    $r->addRoute('GET', '/organization/week-plan/{id:\d+}', ['controller' => $c, 'method' => 'weekPlan']);
    $r->addRoute('GET', '/ajax/organization/week-plan/{id:\d+}', ['controller' => $c, 'method' => 'weekPlanData']);
    $r->addRoute('PUT', '/ajax/organization/week-plan/{id:\d+}', ['controller' => $c, 'method' => 'saveWeekPlan']);
    $r->addRoute('POST', '/ajax/organization/week-plan/{id:\d+}/copy', ['controller' => $c, 'method' => 'copyWeekPlan']);
    // Kto co zrobił [227] : wykonanie zadań wszystkich stanowisk (przełożony), przypomnienie.
    // [457] Audit UX (D-16) : widok « Stanowiska × dni » ekranu Zadania zespołu (to samo prawo « execution »).
    $r->addRoute('GET', '/organization/execution', ['redirect' => '/organization/team-tasks?tab=stanowiska']);
    $r->addRoute('GET', '/ajax/organization/execution', ['controller' => $c, 'method' => 'executionData']);
    $r->addRoute('POST', '/ajax/organization/execution/remind/{id:\d+}', ['controller' => $c, 'method' => 'remindTask']);
    // Zadania zespołu [232] (makiety 7 i 8) : tablica wszystkich grup i osób, filtry, przypomnienia (dzwonek + e-mail, tablet).
    $t = App\Controllers\Web\Organization\TeamTasksController::class;
    $r->addRoute('GET', '/organization/team-tasks', ['controller' => $t, 'method' => 'index']);
    $r->addRoute('GET', '/ajax/organization/team-tasks', ['controller' => $t, 'method' => 'data']);
    $r->addRoute('POST', '/ajax/organization/team-tasks/remind', ['controller' => $t, 'method' => 'remind']);
    $r->addRoute('GET', '/my-tasks', ['controller' => $c, 'method' => 'myTasks']);
    $r->addRoute('PATCH', '/ajax/my-tasks/{id:\d+}', ['controller' => $c, 'method' => 'setStatus']);
    $r->addRoute('POST', '/ajax/organization/positions', ['controller' => $c, 'method' => 'savePosition']);
    $r->addRoute('PATCH', '/ajax/organization/positions/{id:\d+}', ['controller' => $c, 'method' => 'savePosition']);
    $r->addRoute('POST', '/ajax/organization/positions/{id:\d+}/tasks', ['controller' => $c, 'method' => 'addTask']);
    $r->addRoute('PATCH', '/ajax/organization/tasks/{id:\d+}', ['controller' => $c, 'method' => 'updateTask']);
    $r->addRoute('POST', '/ajax/organization/task-categories', ['controller' => $c, 'method' => 'saveCategory']);
    $r->addRoute('PATCH', '/ajax/organization/task-categories/{id:\d+}', ['controller' => $c, 'method' => 'saveCategory']);

    // Zadania z formularzem (protokół zebrania) i śledzenie produkcji.
    $f = App\Controllers\Web\Organization\TaskFormController::class;
    $r->addRoute('GET', '/my-tasks/{id:\d+}/form', ['controller' => $f, 'method' => 'form']);
    $r->addRoute('PUT', '/ajax/my-tasks/{id:\d+}/form', ['controller' => $f, 'method' => 'save']);
    // [247] Kreator zebrania : decyzje na tablety, działania z przeglądów kwartału.
    $r->addRoute('POST', '/ajax/my-tasks/{id:\d+}/form/tablets', ['controller' => $f, 'method' => 'meetingTablets']);
    $r->addRoute('POST', '/ajax/wizard-actions/{id:\d+}', ['controller' => $f, 'method' => 'reviewAction']);
    $r->addRoute('GET', '/task-forms', ['controller' => $f, 'method' => 'list']);
    $r->addRoute('GET', '/task-forms/{id:\d+}', ['controller' => $f, 'method' => 'show']);
    $r->addRoute('GET', '/production/follow-up', ['controller' => $f, 'method' => 'followUp']);
    $r->addRoute('PUT', '/ajax/organization/users/{id:\d+}/position', ['controller' => $c, 'method' => 'assign']);
    $r->addRoute('PUT', '/ajax/organization/users/{id:\d+}/module-role', ['controller' => $c, 'method' => 'moduleRole']);
};
