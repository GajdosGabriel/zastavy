<?php

namespace App\Services\OpenAI;

/** OpenAI odmietla požiadavku s prílohami – skúsi sa bez nich. */
class RejectedAttachments extends \RuntimeException {}
