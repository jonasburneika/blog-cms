<?php

namespace BlogCms\Mcp;

use RuntimeException;

/** A request the tool refuses, with a message meant for Claude to act on. */
class McpToolException extends RuntimeException {}
