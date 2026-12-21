<?php

namespace App\Http\Admin;

use App\Catalog\CatalogImport;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CatalogImportController
{
    /**
     * Import a catalogue.
     *
     * A whole catalogue document (resources/contracts/catalog-import.schema.json): categories, modifier groups with
     * their options, items with their groups and defaults, discounts, reasons, tender options (the card types and
     * e-wallets the till offers), and per outlet its settings, floor plan, item availability and the tender options it
     * switches off; any section may be left out. Each record is matched by its code (an option within its
     * group, a reason by kind and text, an area or table by name within its outlet), created or set exactly as
     * listed, an optional field left out taking its default; its place in its list is its order. Nothing is deleted:
     * records the document's sections leave out are reported `missing`, as they were. The document is checked as a
     * whole and refused whole (`validation_failed`, each problem at its JSON path), then written in one transaction.
     * The same document again changes nothing. Answers, per section, the keys created, updated, unchanged and missing.
     *
     * @response array<string, array{created: list<string>, updated: list<string>, unchanged: list<string>, missing: list<string>}>
     */
    #[Response(200, 'What the import did, by section: `categories`, `modifier_groups`, `modifier_options` (`GROUP/OPTION`), `items`, `discounts`, `reasons` (`kind/text`), `settings` (outlet code), `areas` and `tables` (`OUTLET/name`), `availability` (`OUTLET/ITEM`), `tender_options` (code), `outlet_tender_options` (`OUTLET/code`).')]
    public function __invoke(Request $request, CatalogImport $import): JsonResponse
    {
        return response()->json($import->import($request->json()->all()));
    }
}
