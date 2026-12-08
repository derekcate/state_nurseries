<?php

namespace App\Catalog;

use RuntimeException;

/** A store couldn't be read: robots.txt said no, the site failed, or the page changed. */
class FetchException extends RuntimeException {}
