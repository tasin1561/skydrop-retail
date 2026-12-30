<?php

namespace App\Sources\Exceptions;

/** This provider cannot fetch this kind of page at all: ask the next one, and do not count it as a failure. */
class UnsupportedPageException extends SourceException {}
