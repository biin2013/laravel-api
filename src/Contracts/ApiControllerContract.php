<?php

namespace Biin2013\LaravelApi\Contracts;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaceable contract that represents the controller base-class behaviour.
 *
 * The whole receive -> handle -> respond pipeline lives behind this single
 * contract. The business-facing base class (ApiController) delegates to it,
 * so rebinding this contract swaps the base-class behaviour for every
 * single-action controller at once. Routes and business handle() methods stay
 * untouched.
 */
interface ApiControllerContract
{
    /**
     * Run the single-action pipeline for the given controller instance.
     */
    public function execute(object $controller, Request $request): Response;
}
