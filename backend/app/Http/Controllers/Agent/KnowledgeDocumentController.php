<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Http\Resources\Agent\KnowledgeDocumentResource;
use App\Models\KnowledgeDocument;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class KnowledgeDocumentController extends Controller
{
    /** Knowledge base, to build the RAG index */
    public function __invoke(): AnonymousResourceCollection
    {
        return KnowledgeDocumentResource::collection(KnowledgeDocument::orderBy('id')->get());
    }
}
