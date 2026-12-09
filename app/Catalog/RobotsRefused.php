<?php

namespace App\Catalog;

/** robots.txt doesn't allow the request, or couldn't be read (which means stay out). */
class RobotsRefused extends FetchException {}
