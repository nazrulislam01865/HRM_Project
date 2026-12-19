<?php

namespace Itqan\TranslationEngine;

use RuntimeException;

/** An admin action that cannot go ahead; the message is shown to the admin as is. */
class TranslationConflict extends RuntimeException {}
