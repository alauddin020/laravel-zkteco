<?php

namespace Alal\Zkteco\Support;

/**
 * ZK protocol command & reply codes.
 */
final class Command
{
    public const CONNECT        = 1000;
    public const EXIT           = 1001;
    public const ENABLE_DEVICE  = 1002;
    public const DISABLE_DEVICE = 1003;
    public const RESTART        = 1004;
    public const POWEROFF       = 1005;
    public const REFRESH_DATA   = 1013;
    public const GET_VERSION    = 1100;
    public const AUTH           = 1102;
    public const AUTH_EXT       = 1106;
    public const OPTIONS_WRQ    = 12;

    public const CRYPTO_DMC_EXCHANGE    = 10063;
    public const CRYPTO_KEY_EXCHANGE    = 10064;
    public const CRYPTO_CONFIRM_SESSION = 10065;

    public const PREPARE_DATA   = 1500;
    public const DATA           = 1501;
    public const FREE_DATA      = 1502;
    public const PREPARE_BUFFER = 1503;
    public const READ_BUFFER    = 1504;

    public const USER_WRQ       = 8;
    public const USERTEMP_RRQ   = 9;
    public const OPTIONS_RRQ    = 11;
    public const ATTLOG_RRQ     = 13;
    public const CLEAR_ATTLOG   = 15;
    public const DELETE_USER    = 18;
    public const GET_FREE_SIZES = 50;
    public const GET_TIME       = 201;
    public const SET_TIME       = 202;

    public const ACK_OK         = 2000;
    public const ACK_ERROR      = 2001;
    public const ACK_DATA       = 2002;
    public const ACK_UNAUTH     = 2005;
    public const ACK_AUTH_LOCK  = 2032;
    public const ACK_CHALLENGE  = 6001; // secure pull (RSA/AES) firmware

    public const FCT_ATTLOG     = 1;
    public const FCT_USER       = 5;

    public const PRIVILEGE_USER  = 0;
    public const PRIVILEGE_ADMIN = 14;
}
