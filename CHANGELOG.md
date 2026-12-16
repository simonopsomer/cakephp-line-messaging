# Changelog

## 0.1.0 - unreleased

- Layout helpers on `FlexBuilder`: `addTitleCard()`, `addKeyValue()`/`addKeyValues()`/`keyValue()`, `addButtons()`, `addNotice()`.
- Initial release, extracted from an internal CakePHP 5 app.
- `FlexBuilder` (fluent Flex Message builder), `FlexMessage` (send / queue), `LineApiClient`
  (push, profile, message content, rich menus, LIFF id-token verification), batching queue with
  per-chunk delivery tracking and LINE retry keys.
