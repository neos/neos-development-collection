Feature: Accessing content subgraphs of a content repository without content dimensions

  Background:
    Given using no content dimensions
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

  Scenario: Accessing the content subgraph of the dimension space point without dimensions
    When I access the content subgraph for workspace "live" and dimension space point {}
    Then no exception should be thrown

  Scenario: Accessing the content subgraph of a dimension space point with dimensions
    When I access the content subgraph for workspace "live" and dimension space point {"language":"de"}
    Then an exception of type "DimensionSpacePointNotFound" should be thrown with code 1505929456
