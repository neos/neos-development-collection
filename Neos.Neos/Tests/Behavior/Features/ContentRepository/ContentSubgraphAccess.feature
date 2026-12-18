Feature: Accessing content subgraphs only for dimension space points of the configured content dimensions

  Background:
    Given using the following content dimensions:
      | Identifier | Values      | Generalizations  |
      | language   | mul, de, en | de->mul, en->mul |
    And using the following node types:
    """yaml
    'Neos.ContentRepository.Testing:Document': {}
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And the command CreateRootWorkspace is executed with payload:
      | Key                | Value           |
      | workspaceName      | "live"          |
      | newContentStreamId | "cs-identifier" |

  Scenario Outline: Accessing the content subgraph of a dimension space point within the allowed dimension subspace
    When I access the content subgraph for workspace "live" and dimension space point <dimensionSpacePoint>
    Then no exception should be thrown

    Examples:
      | dimensionSpacePoint |
      | {"language":"mul"}  |
      | {"language":"de"}   |
      | {"language":"en"}   |

  Scenario Outline: Accessing the content subgraph of a dimension space point outside the allowed dimension subspace
    When I access the content subgraph for workspace "live" and dimension space point <dimensionSpacePoint>
    Then an exception of type "DimensionSpacePointNotFound" should be thrown with code 1505929456

    Examples:
      | dimensionSpacePoint              |
      | {"language":"fr"}                |
      | {"country":"de"}                 |
      | {"language":"de","country":"de"} |
      | {}                               |

  Scenario: Accessing the content subgraph of a workspace that does not exist with an invalid dimension space point
    When I access the content subgraph for workspace "non-existing" and dimension space point {"language":"fr"}
    Then an exception of type "WorkspaceDoesNotExist" should be thrown
